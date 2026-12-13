# Taking the FIS draw service to production

The goal: on race morning the draw works, and if anything is wrong FIS IT knows before the
Technical Delegate (TD) does. If the service is down at the draw time anyway, the TD switches to
the offline backup at T−15 min and nothing is lost.

## 1. Hosting

**AWS EC2, Zurich region (`eu-central-2`)**: one plain Ubuntu 24.04 server per environment
(dev, staging, production), set up as in `deploy/linux/SERVER_SETUP.md`. No containers and no
load balancer: the load is a few hundred draws a season, so one machine is plenty.

- Data stays in Switzerland, next to FIS headquarters.
- Each server runs nginx (TLS from Let's Encrypt), PHP-FPM 8.4 and two systemd services, the
  queue worker and the scheduler. systemd restarts them if they stop.
- Each server has an Elastic IP, so the DNS name stays the same if the machine is replaced.
- **Production database:** RDS MySQL 8.4, single zone, with automated backups and 7-day
  point-in-time recovery. The data then survives the loss of the EC2 machine, and backups need
  no work from us. Dev and staging run MySQL on the server itself.
- **If the production machine fails:** EC2 auto-recovery (a CloudWatch alarm on the system
  status check) restarts it on healthy hardware with the same disk and IP, usually within a few
  minutes. A full rebuild from the setup page plus a deploy takes about 30 minutes. On race day
  the offline backup covers the gap either way (section 5).

```mermaid
flowchart LR
  TD[TD laptop at the venue] -->|HTTPS| EC2
  Teams[Teams / public verify page] -->|HTTPS| EC2
  Uptime[Better Stack Uptime<br/>3 locations, 30 s] -->|GET /health/ready + test draw| EC2
  subgraph AWS eu-central-2
    EC2[EC2 production<br/>nginx, PHP-FPM, worker, scheduler<br/>Elastic IP] --> RDS[(RDS MySQL 8.4<br/>automated backups)]
    EC2 -->|hourly audit head| S3[(S3 Object Lock)]
    EC2 -->|logs, metrics| CW[CloudWatch]
    EC2 --> SES[SES email]
  end
  EC2 --> TW[Twilio SMS]
  EC2 -->|first round after the request| DR[drand quicknet relays]
  Offline[Offline backup app<br/>on TD laptop + USB] -. upload within 24 h .-> EC2
```

### Monthly cost (approximate, list prices, December 2026)

| Item | Production setting | USD / month |
| --- | --- | --- |
| EC2 production | `t4g.small` (2 vCPU, 2 GB), 20 GB gp3, Elastic IP | 20 |
| RDS MySQL 8.4 | `db.t4g.micro`, single zone, 20 GB gp3, 7-day point-in-time recovery | 20 |
| EC2 dev and staging | `t4g.small` each, MySQL on the server, dev stopped at night | 30 |
| CloudWatch | Agent logs kept 30 days, metrics, alarms | 10 |
| Secrets Manager, S3 Object Lock | a few secrets, audit anchors | 5 |
| Better Stack Uptime | 30 s checks from 3 locations, SMS and email | 30 |
| SES and Twilio SMS | Low volume | 10 |
| AWS Business Support+ | Answer within 30 minutes for critical cases; from $29 a month, tiered by spend | about 30 |
| **Total** | | **about 155** |

These figures need confirming in the AWS Pricing Calculator before a budget is fixed.

## 2. From Git to production

GitHub Actions, three long-lived branches and one EC2 server per environment (plain Linux:
nginx, PHP-FPM and two systemd services; no Docker outside local development).

| Branch / trigger | Workflow | What runs |
| --- | --- | --- |
| Pull request into `dev`, `staging` or `master` | `ci.yml` | Lint: Pint (PHP), `vue-tsc`/`tsc` (TypeScript). Tests: PHPUnit against MySQL 8.4 (includes the uniformity tests and OpenAPI conformance), Vitest for draw-core (shared test vectors), the online and the offline app, the Python verifier on the test vectors. Builds both frontends. |
| Merge into `dev` | `deploy.yml` | All of CI again on the merged commit, then one release is built and deployed to the **dev** server. |
| Merge into `staging` | `deploy.yml` | The same, to the **staging** server. |
| `master` | ruleset | No direct pushes, no force pushes, no deletion. Changes arrive only as pull requests that pass every CI check, are up to date with master, and have one approval from someone other than the author and the last pusher. Nobody can bypass it, admins included (`.github/rulesets/master.json`, applied by `scripts/github/protect-master.sh`). |
| **production** | `deploy-production.yml`, manual only | Actions > Deploy production > Run workflow, on master, typing "production" and a reason. CI runs again, then the GitHub Environment `production` waits for a required reviewer before the release is deployed. Nothing triggers it automatically. |

Each deploy (`deploy-release.yml`) builds a tarball once (Composer without dev packages, both
frontends built), uploads it with its SHA-256 over SSH, and runs `deploy/linux/deploy.sh`
on the server: migrations, an atomic switch of the `current` symlink, reload, a health check
and automatic return to the previous release if the check fails. The pipeline then checks
`/health/ready` from outside. Server setup and the GitHub secrets each environment needs are
in `deploy/linux/SERVER_SETUP.md`.

**Rollback.** `deploy.sh` returns to the previous release by itself when the health check
fails. Manually: point `/srv/fis-draw/current` at one of the last 5 releases in
`/srv/fis-draw/releases`, reload PHP-FPM and restart the two services (under a minute), or
revert the change on master and run the production workflow again. Migrations are expand-then-contract only (add a column,
deploy, backfill, remove the old one in a later release), so the previous release always works
with the current schema. A database restore is the last resort: RDS point-in-time recovery in production.

**Change freeze.** No production deploys from 18:00 the day before a race until the last race
of the day has started. The production approver checks the FIS race calendar before approving.

The offline backup HTML file is a release artefact of the same pipeline, published with its
SHA-256 (`fis-draw-offline.html.sha256`, written by the build). A file cannot hash itself, so the TD
compares the hash of the copy on the laptop with the published one before race day; the printed
protocol shows the app version.

## 3. Secrets and configuration

| What | Where |
| --- | --- |
| Non-secret settings (`APP_ENV`, `APP_URL`, `DRAND_RELAYS`, `DRAND_CHAIN_HASH`, thresholds) | `/srv/fis-draw/shared/.env` on each server, from `api/.env.example` |
| `APP_KEY`, the database password for `fis_app`, Twilio and Better Stack tokens | AWS Secrets Manager, one secret per environment. The server's instance role may read only its own secret; a small script writes it into `shared/.env` (mode 600, owner `fisdraw`) when it changes |
| Draw signing key (ECDSA P-256) | `shared/storage/app/keys/draw-signing.pem` on the server, created on first start, mode 600. A copy is kept in Secrets Manager so a rebuilt server signs with the same key. The public key is published at `/signing-key` and in the repository. Moving the key into AWS KMS, so it can never be copied, is a possible later step: only `Signer` changes |
| Deploy access | One SSH key per environment, held as a GitHub Environment secret and allowed only as the `fisdraw` user; port 22 open to GitHub's runners and the FIS office only. No AWS keys in GitHub |
| Local | `api/.env.example` committed, `.env` ignored; Compose generates an `APP_KEY` and a signing key on first start |

The production database has separate users: a migrator (DDL, used only by `deploy.sh`) and
`fis_app` (data only). Draws, results and audit events are protected by triggers that refuse
UPDATE and DELETE, so even the application user cannot rewrite them. The hourly audit anchor
in S3 Object Lock (compliance mode, 10 years) catches anyone who drops the triggers.

## 4. Monitoring and alerting: knowing before the TD does

Two layers, because a monitor inside the service cannot report that the service is down.

**Outside (is it reachable):** Better Stack Uptime (UptimeRobot or Grafana Synthetic Monitoring
are equivalent).

| Signal | Threshold | Alert |
| --- | --- | --- |
| `GET /health/ready` from Frankfurt, Zurich and London | 2 consecutive failures | SMS + email |
| Synthetic test draw (`POST /draws` with `"mode":"test"`) | 1 failure; every 5 min, every 1 min from 06:00 on race days | SMS + email |
| TLS certificate expiry | under 21 days | email |

**Inside (is it working correctly):** CloudWatch (the CloudWatch agent on the server ships the
nginx and Laravel logs and memory and disk metrics) plus the app's own monitors.

| Signal | Threshold | Alert |
| --- | --- | --- |
| EC2 system or instance status check failed | 2 min | auto-recovery, then SMS + email |
| nginx HTTP 5xx rate (log metric filter) | over 1 % for 5 min | email; SMS on race days |
| p95 latency of `POST /draws` (from the access log) | over 2 s for 5 min | email |
| CPU, memory, free disk on the server | 80 %, 90 %, under 2 GB | email |
| Worker or scheduler service not running | 2 min | email |
| Any `draw_failures` row in official mode (monitor `draw_failures`) | 1 | SMS + email at once |
| drand fetch failures (monitor `drand`) | 2 consecutive checks | email |
| Audit chain or anchor mismatch (monitor `audit_chain`) | 1 | SMS + email |
| Failure spool not empty (monitor `spool`) | 2 consecutive checks | email |
| RDS CPU, free storage, connections | 80 %, under 2 GB, 80 % of max | email |

The app's monitors (`php artisan monitors:check`, every 30 s from the scheduler) deduplicate:
2 failures open one incident, each recipient gets one message per channel (enforced by a unique
index, so two workers cannot both send it), one reminder follows after 30 minutes if nobody
acknowledged it, and 3 consecutive passes resolve it with one "resolved" message. The next
failure opens a new incident.

On race morning the TD runs a test draw at T−60 min from the venue: that proves the venue
network, their login and the whole path end to end.

## 5. Failure modes and the manual fallback

| Failure | Detected by | Effect | Response |
| --- | --- | --- | --- |
| PHP-FPM, worker or scheduler stops | systemd, CloudWatch | Seconds | systemd restarts it |
| Production server fails | EC2 status check, external monitor | Service down for a few minutes | EC2 auto-recovery on new hardware, same disk and IP; otherwise rebuild and deploy (about 30 min). On race day the TD uses the offline backup |
| Bad deploy | `deploy.sh` health check, pipeline smoke test, synthetic draw | Draws fail | Automatic return to the previous release; the change freeze prevents this on race mornings |
| Database unreachable | `/health/ready` | Errors until it is back | RDS restarts or is restored from point-in-time backup; the TD's client retries with the same `Idempotency-Key`, so a lost response never becomes a second draw |
| Database fails during a draw | Exception handler | 503 with a `failure_id`, no draw stored | The failure is in `draw_failures`, or in the spool file and the logs if the database is the problem; replayed automatically; SMS to on-call |
| drand unreachable | `drand` monitor, 503 on the request | No draw is made | Retry; after 2 min the TD switches to the offline backup |
| Region outage or AWS account problem | External monitor | Service down | Offline backup on the day; restore in `eu-central-1` from the daily snapshot copy (RTO 4 h, RPO 24 h) |
| Venue internet down | TD | API unreachable from the venue | Offline backup on the TD laptop; upload within 24 h |
| Laptop dead too | TD | Nothing electronic | Bag draw with numbered tokens and two witnesses; entered later as `source = manual` with the signed form scanned |

**The rule for the TD:** if the online system is not usable at T−15 min, switch to the backup
laptop. Do not wait for a fix.

The backup is `fis-draw-offline.html` (download it from `/app/offline/fis-draw-offline.html`), a single file on the TD laptop and a USB stick. It runs the
same ceremony with the same algorithm (shared `draw-core` package, checked against the same test
vectors in CI): lock the start list, show the sealed commitment, two team captains roll ten
ten-sided dice, a 10-minute window, one press. The TD types the race-clock time; a gap over 60
seconds from the laptop clock asks for a reason. It prints a signable protocol with every
timestamp, the dice, the secret and a QR code, and saves a `.fisdraw.json` file. Back online,
`POST /draws/offline` recomputes the whole draw from that file and refuses it on any difference.

The full step-by-step procedure for the TD is in "Race-day draw procedure for the Technical
Delegate".
