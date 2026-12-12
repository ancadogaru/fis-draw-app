# Taking the FIS draw service to production

The goal: on race morning the draw works, and if anything is wrong FIS IT knows before the
Technical Delegate (TD) does. If the service is down at the draw time anyway, the TD switches to
the offline backup at T−15 min and nothing is lost.

## 1. Hosting

**AWS, Zurich region (`eu-central-2`)**: ECS Fargate for the containers, RDS for MySQL Multi-AZ,
KMS for the signing key.

- Data stays in Switzerland, next to FIS headquarters.
- RDS Multi-AZ fails over to the standby in 60–120 s without anyone awake.
- The signing key is a KMS asymmetric key (`ECC_NIST_P256`, `SIGN_VERIFY`); the private key never
  leaves KMS, so nobody, including FIS IT, can sign a forged draw record outside the service.
- Fargate means no servers to patch; the same images run locally with `docker compose up`.

Alternative if FIS prefers a Swiss provider: Exoscale (Geneva and Zurich zones) with its managed
MySQL (DBaaS) and SKS Kubernetes. It lacks a KMS-equivalent HSM signing service, so the key would
live in a secrets store instead.

```mermaid
flowchart LR
  TD[TD laptop at the venue] -->|HTTPS| ALB
  Teams[Teams / public verify page] -->|HTTPS| CF[CloudFront] --> ALB
  Uptime[Better Stack Uptime<br/>3 locations, 30 s] -->|GET /health/ready + test draw| ALB
  subgraph AWS eu-central-2
    ALB[Application Load Balancer + ACM] --> N1[nginx + app task AZ a]
    ALB --> N2[nginx + app task AZ b]
    W[worker task] & S[scheduler task]
    N1 & N2 & W & S --> RDS[(RDS MySQL 8.4<br/>Multi-AZ)]
    N1 & N2 -->|Sign| KMS[KMS P-256 key]
    S -->|hourly audit head| S3[(S3 Object Lock)]
    N1 & N2 & W & S -->|stdout JSON| CW[CloudWatch Logs]
    W --> SES[SES email] & TW[Twilio SMS]
  end
  N1 & N2 -->|first round after the press| DR[drand quicknet relays]
  Offline[Offline backup app<br/>on TD laptop + USB] -. upload within 24 h .-> ALB
```

### Monthly cost (approximate, list prices, December 2026)

| Item | Production setting | USD / month |
| --- | --- | --- |
| ECS Fargate | 2 web tasks (nginx + app, 0.5 vCPU, 1 GB) in 2 AZs, 1 worker, 1 scheduler (0.25 vCPU, 0.5 GB) | 70 |
| RDS MySQL 8.4 | `db.t4g.small`, Multi-AZ, 20 GB gp3, 7-day point-in-time recovery | 85 |
| Application Load Balancer | 1, with ACM certificate | 25 |
| Networking | VPC endpoints for ECR, Secrets Manager, KMS, Logs instead of a NAT gateway | 30 |
| CloudWatch | Logs kept 30 days, metrics, alarms | 15 |
| Secrets Manager, KMS, S3 Object Lock | 5 secrets, 1 key, audit anchors | 10 |
| Better Stack Uptime | 30 s checks from 3 locations, SMS and email | 30 |
| SES and Twilio SMS | Low volume | 10 |
| Staging and dev | Single-AZ, smallest sizes, dev stopped at night | 110 |
| **Total** | | **about 385** |

These figures need confirming in the AWS Pricing Calculator before a budget is fixed. Load is
tiny (a few hundred draws a season); the cost is driven by keeping two AZs and a standby
database always ready, which is the point.

## 2. From Git to production

GitHub Actions, three long-lived branches and one server per environment (plain Linux:
nginx, PHP-FPM, MySQL and two systemd services; no Docker outside local development).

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
re-run the production workflow on an older master commit. Migrations are expand-then-contract only (add a column,
deploy, backfill, remove the old one in a later release), so the previous release always works
with the current schema. A database restore is the last resort: from the nightly dump plus the binary log.

**Change freeze.** No production deploys from 18:00 the day before a race until the last race
of the day has started. The production job checks the FIS race calendar and refuses to run.

The offline backup HTML file is a release artefact of the same pipeline, published with its
SHA-256 (`fis-draw-offline.html.sha256`, written by the build). A file cannot hash itself, so the TD
compares the hash of the copy on the laptop with the published one before race day; the printed
protocol shows the app version.

## 3. Secrets and configuration

| What | Where |
| --- | --- |
| Non-secret settings (`APP_ENV`, `DRAND_RELAYS`, `DRAND_CHAIN_HASH`, `CEREMONY_WINDOW_MINUTES`, thresholds) | ECS task definition, per environment, in Git (Terraform) |
| `APP_KEY`, DB password for `fis_app`, Twilio and Better Stack tokens | AWS Secrets Manager, injected through the task definition's `secrets` block; DB password rotated every 30 days by the RDS rotation Lambda |
| Draw signing key | KMS asymmetric key, used through `kms:Sign` only; the task role may sign but not export or delete. The public key is published at `/signing-key` and in the repository |
| CI access to AWS | GitHub OIDC to an IAM role per environment; no long-lived AWS keys anywhere |
| Local | `api/.env.example` committed, `.env` ignored; Compose generates an `APP_KEY` and a signing key on first start |

The production database has separate users: a migrator (DDL, used only by the migration task)
and `fis_app` (data only). Draws, results and audit events are protected by triggers that refuse
UPDATE and DELETE, so even the application user cannot rewrite them; the hourly audit anchor in
S3 Object Lock (compliance mode, 10 years) catches anyone who drops the triggers.

## 4. Monitoring and alerting: knowing before the TD does

Two layers, because a monitor inside the service cannot report that the service is down.

**Outside (is it reachable):** Better Stack Uptime (UptimeRobot or Grafana Synthetic Monitoring
are equivalent).

| Signal | Threshold | Alert |
| --- | --- | --- |
| `GET /health/ready` from Frankfurt, Zurich and London | 2 consecutive failures | SMS + email |
| Synthetic test draw (`POST /draws` with `"mode":"test"`) | 1 failure; every 5 min, every 1 min from 06:00 on race days | SMS + email |
| TLS certificate expiry | under 21 days | email |

**Inside (is it working correctly):** CloudWatch alarms plus the app's own monitors.

| Signal | Threshold | Alert |
| --- | --- | --- |
| ALB HTTP 5xx rate | over 1 % for 5 min | email; SMS on race days |
| p95 latency of `POST /draws` | over 2 s for 5 min | email |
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
| One web task dies | ALB health check | None, the other AZ serves | ECS replaces it in about 1 min |
| Bad deploy | Circuit breaker, synthetic draw | Draws fail | Automatic rollback; the change freeze prevents this on race mornings |
| RDS primary fails | RDS event, `/health/ready` | 60–120 s of errors | Multi-AZ failover; the TD's client retries with the same `Idempotency-Key`, so a lost response never becomes a second draw |
| Database fails during a draw | Exception handler | 503 with a `failure_id`, no draw stored | The failure is in `draw_failures`, or in the spool file and the logs if the database is the problem; replayed automatically; SMS to on-call |
| drand unreachable | `drand` monitor, 503 on the press | The press is recorded, the round is fixed | Retry the reveal (same round, same order); after 2 min the TD switches to the offline backup |
| Region outage or AWS account problem | External monitor | Service down | Offline backup on the day; restore in `eu-central-1` from the cross-region snapshot copy (RTO 4 h, RPO 5 min) |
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
