# Taking the FIS draw service to production

The goal: on race morning the draw works, and if anything is wrong FIS IT knows before the
Technical Delegate (TD) does. If only the randomness beacon (drand) is down, the TD draws online
with dice rolled in front of the jury. If the service itself is down at the draw time, the TD switches
to the offline backup at T−15 min and nothing is lost.

## 1. Hosting

**Infomaniak Public Cloud** (Swiss company, OpenStack, data centres in Geneva and Winterthur):
one plain Ubuntu 24.04 instance per environment (dev, staging, production), set up as in
`deploy/linux/SERVER_SETUP.md`. No containers and no load balancer: the load is a few hundred
draws a season, so one machine is plenty.

- Data and company stay in Switzerland: no US parent, so the US CLOUD Act does not reach it.
- Each instance runs nginx (TLS from Let's Encrypt), PHP-FPM 8.4 and one systemd service, the
  scheduler (monitors, alerts, failure replay, audit anchors). systemd restarts it if it stops.
- Each instance has a floating IP, so the DNS name stays the same if the machine is replaced.
- **Production database:** Infomaniak Database Service, MySQL Essential (1 vCPU, 4 GB, 80 GB,
  one node, automatic backups). Dev and staging run MySQL on the instance itself.
- **Audit anchors:** Infomaniak S3 object storage with Object Lock.
- **Backups we run ourselves:** Infomaniak does not back up instances. Three copies, each
  for a different risk:
  1. *Nightly volume snapshot* of the production instance (OpenStack API, 7 kept). It stays on
     Infomaniak's block storage in the same data centre: the fastest restore of a whole server
     (about 30 minutes), but lost with that data centre or the account.
  2. *Nightly dump to object storage:* `mysqldump` of the production database plus a tarball of
     `shared/storage` (signing key, failure spool), sent to Infomaniak S3. Infomaniak replicates
     it to its second Swiss data centre, and Object Lock (30 days) means nobody can delete or
     overwrite a copy, even with our credentials. The hourly audit anchors live in the same storage.
  3. *Weekly copy outside Infomaniak* (an AWS S3 bucket in Zurich or a server at FIS), against
     losing the Infomaniak account itself: Infomaniak deletes a terminated project after 7 days.
  The managed MySQL service also keeps its own automatic backups.
- **If the production instance fails:** there is no automatic recovery onto new hardware.
  We rebuild from the last snapshot (or from the setup page plus a deploy) and move the
  floating IP, about 30 minutes. On race day the offline backup covers the gap (section 5).

```mermaid
flowchart LR
  TD[TD laptop at the venue] -->|HTTPS| VM
  Teams[Teams / public verify page] -->|HTTPS| VM
  Uptime[Better Stack Uptime<br/>3 locations, 30 s] -->|GET /health/ready + test draw| VM
  subgraph Infomaniak Public Cloud, Switzerland
    VM[Production instance<br/>nginx, PHP-FPM, scheduler<br/>floating IP] --> DB[(MySQL Essential<br/>automatic backups)]
    VM -->|hourly audit head, nightly dump| S3[(S3 object storage<br/>Object Lock)]
  end
  VM -->|logs| BSL[Better Stack Logs]
  VM --> MAIL[SMTP email] & TW[Twilio SMS]
  VM -->|first round after START| DR[drand quicknet relays]
  Offline[Offline backup app<br/>on TD laptop + USB] -. upload within 24 h .-> VM
```

### Monthly cost (approximate, December 2026)

| Item | Production setting | Per month |
| --- | --- | --- |
| Production instance | 2 vCPU, 4 GB, 20 GB disk, floating IP | about CHF 10 |
| MySQL Essential | 1 vCPU, 4 GB, 80 GB, automatic backups (CHF 0.03 an hour) | CHF 22 |
| Snapshots, object storage | nightly snapshots, dumps, audit anchors | about CHF 3 |
| Copy outside Infomaniak | weekly, a few GB | about CHF 2 |
| Dev and staging | 2 small instances, MySQL on the instance | about CHF 16 |
| **Infomaniak total** | | **about CHF 52** |
| Support Plus (optional) | guaranteed answer within 4 business hours | CHF 50 |
| Better Stack Uptime and Logs | 30 s checks from 3 locations, SMS and email, log search | about USD 30 |
| Twilio SMS | low volume | about USD 5 |

Instance prices come from Infomaniak's price page and a 2026 comparison; confirm them in
Infomaniak's calculator before a budget is fixed. Infomaniak has announced price increases
from 1 January 2027.

### Drawbacks compared with AWS, and how we cover them

| Drawback | What we do about it |
| --- | --- |
| MySQL Essential has one node and **no SLA**. Multi-zone and an SLA start with the Business plan | Automatic backups plus our own nightly dump; the offline backup on race day. Move to Business if FIS wants a standby |
| No automatic backup of instances | Nightly snapshot, nightly dump to replicated object storage with Object Lock, weekly copy outside Infomaniak; each job pings a monitor |
| No automatic recovery of a failed instance | Rebuild from snapshot and move the floating IP, about 30 minutes |
| No managed secrets store or key management service (only OpenStack Barbican, without a product page) | Secrets in `.env` on the server, mode 600; a sealed copy of the signing key kept offline by FIS IT |
| No log or metrics service beyond basic OpenStack metrics | Better Stack Logs and Uptime from outside |
| Both regions in Switzerland, no failover to another country | Restore in the second Swiss region from the object-storage copy; the offline backup on race day |
| Included support has no response time; phone only weekdays 9:00–18:00 | Support Plus (CHF 50) gives 4 business hours, still not weekends. Race-day problems are handled by the offline backup, not by waiting for support |
| Reported incidents in 2026, including a 4-hour power outage in one data centre in July | Test draw at T−60 min; offline switch at T−15 min |
| Smaller ecosystem: the Terraform provider covers only Kubernetes, MySQL and DNS | Servers are set up from `SERVER_SETUP.md`; the pipelines need only SSH, so moving providers later is cheap |

## 2. From Git to production

GitHub Actions, three long-lived branches and one server per environment (plain Linux:
nginx, PHP-FPM and one systemd service, the scheduler; no Docker outside local development).

| Branch / trigger | Workflow | What runs |
| --- | --- | --- |
| Pull request into `develop`, `staging` or `main` | `ci.yml` | Static analysis: PHPStan with Larastan (level 6, `api/phpstan.neon`). Code style: PHP CS Fixer (`api/.php-cs-fixer.dist.php`). Lint: `vue-tsc`/`tsc` (TypeScript). Tests: PHPUnit against MySQL 8.4 (includes the uniformity tests and OpenAPI conformance), Vitest for draw-core (shared test vectors), the shared `ui` components, the online and the offline app, the Python verifier on the test vectors. Builds both frontends. |
| Merge into `develop` | `deploy.yml` | All of CI again on the merged commit, then one release is built and deployed to the **dev** server. |
| Merge into `staging` | `deploy.yml` | The same, to the **staging** server. |
| `main` | ruleset | No direct pushes, no force pushes, no deletion. Changes arrive only as pull requests that pass every CI check, are up to date with main, and have one approval from someone other than the author and the last pusher. Nobody can bypass it, admins included (`.github/rulesets/main.json`, applied by `scripts/github/protect-main.sh`). |
| **production** | `deploy-production.yml`, manual only | Actions > Deploy production > Run workflow, on main, typing "production" and a reason. CI runs again, then the GitHub Environment `production` waits for a required reviewer before the release is deployed. Nothing triggers it automatically. |

Each deploy (`deploy-release.yml`) builds a tarball once (Composer without dev packages, both
frontends built), uploads it with its SHA-256 over SSH, and runs `deploy/linux/deploy.sh`
on the server: migrations, an atomic switch of the `current` symlink, reload, a health check
and automatic return to the previous release if the check fails. The pipeline then checks
`/health/ready` from outside. Server setup and the GitHub secrets each environment needs are
in `deploy/linux/SERVER_SETUP.md`.

**Rollback.** `deploy.sh` returns to the previous release by itself when the health check
fails. Manually: point `/srv/fis-draw/current` at one of the last 5 releases in
`/srv/fis-draw/releases`, reload PHP-FPM and restart the scheduler (under a minute), or
revert the change on main and run the production workflow again. Migrations are expand-then-contract only (add a column,
deploy, backfill, remove the old one in a later release), so the previous release always works
with the current schema. A database restore is the last resort: from the provider's automatic backup or our nightly dump.

**Change freeze.** No production deploys from 18:00 the day before a race until the last race
of the day has started. The production approver checks the FIS race calendar before approving.

The offline backup HTML file is a release artefact of the same pipeline, published with its
SHA-256 (`fis-draw-offline.html.sha256`, written by the build). A file cannot hash itself, so the TD
compares the hash of the copy on the laptop with the published one before race day; the printed
draw page shows the app version.

## 3. Secrets and configuration

| What | Where |
| --- | --- |
| Non-secret settings (`APP_ENV`, `APP_URL`, `DRAND_RELAYS`, `DRAND_CHAIN_HASH`, `AUDIT_ANCHOR_DISK`, thresholds) | `/srv/fis-draw/shared/.env` on each server, from `api/.env.example` |
| `APP_KEY`, the database password for `fis_app`, object storage keys, Twilio and Better Stack tokens | The same `.env`, mode 600, owner `fisdraw`, readable by nobody else. The master copy is in FIS IT's password manager, one entry per environment |
| Draw signing key (ECDSA P-256) | `shared/storage/app/keys/draw-signing.pem` on the server, created on first start, mode 600. FIS IT keeps an encrypted copy offline so a rebuilt server signs with the same key. The public key is published at `/signing-key` and in the repository |
| Deploy access | One SSH key per environment, held as a GitHub Environment secret and allowed only as the `fisdraw` user; port 22 open to GitHub's runners and the FIS office only (security group) |
| Local | `api/.env.example` committed, `.env` ignored; Compose generates an `APP_KEY` and a signing key on first start |

The production database has separate users: a migrator (DDL, used only by `deploy.sh`) and
`fis_app` (data only). Draws, results and audit events are protected by triggers that refuse
UPDATE and DELETE, so even the application user cannot rewrite them. The hourly audit anchor
in S3 with Object Lock (compliance mode, 10 years) catches anyone who drops the triggers.
`audit:anchor` writes to the disk named by `AUDIT_ANCHOR_DISK`; using S3 needs the
`league/flysystem-aws-s3-v3` package, not yet added.

## 4. Monitoring and alerting: knowing before the TD does

Two layers, because a monitor inside the service cannot report that the service is down.

**Outside (is it reachable):** Better Stack Uptime (UptimeRobot or Grafana Synthetic Monitoring
are equivalent).

| Signal | Threshold | Alert |
| --- | --- | --- |
| `GET /health/ready` from Frankfurt, Zurich and London | 2 consecutive failures | SMS + email |
| Synthetic test draw (`POST /draws` with `"mode":"test"`, the token below) | 1 failure; every 5 min, every 1 min from 06:00 on race days | SMS + email |
| TLS certificate expiry | under 21 days | email |
| Nightly snapshot and dump (heartbeat pinged by the backup job) | missing for 26 h | email |

The synthetic draw signs in as its own user, created once per environment with
`php artisan user:create uptime-monitor@fis-draw.local --role=official --token-hours=2160`.
The printed token (90 days) goes into the Better Stack check as an `Authorization: Bearer`
header; a calendar reminder renews it after 80 days. Test draws are never public, and at one a
minute they stay well under the limit of 10 draws a minute per account.

**Inside (is it working correctly):** Better Stack Logs (its agent on the server ships the
nginx and Laravel logs, CPU, memory and disk) plus the app's own monitors.

| Signal | Threshold | Alert |
| --- | --- | --- |
| nginx HTTP 5xx rate | over 1 % for 5 min | email; SMS on race days |
| p95 latency of `POST /draws` (from the access log) | over 2 s for 5 min | email |
| CPU, memory, free disk on the server | 80 %, 90 %, under 2 GB | email |
| Scheduler service not running | 2 min | email |
| Any `draw_failures` row in official mode (monitor `draw_failures`) | 1 | SMS + email at once |
| Randomness beacon (drand) fetch failures (monitor `beacon`) | 2 consecutive checks | email |
| Audit chain or anchor mismatch (monitor `audit_chain`) | 1 | SMS + email |
| Failure spool not empty (monitor `spool`) | 2 consecutive checks | email |

The app's monitors (`php artisan monitors:check`, every 30 s from the scheduler) deduplicate:
2 failures open one incident, each recipient gets one message per channel (enforced by a unique
index, so two scheduler runs cannot both send it), one reminder follows after 30 minutes if nobody
acknowledged it, and 3 consecutive passes resolve it with one "resolved" message. The next
failure opens a new incident.

On race morning the TD runs a test draw at T−60 min from the venue: that proves the venue
network, their login and the whole path end to end.

## 5. Failure modes and the manual fallback

| Failure | Detected by | Effect | Response |
| --- | --- | --- | --- |
| PHP-FPM or the scheduler stops | systemd, Better Stack | Seconds | systemd restarts it |
| Production instance fails | External monitor | Service down | Rebuild from the last snapshot and move the floating IP (about 30 min). On race day the TD uses the offline backup |
| Bad deploy | `deploy.sh` health check, pipeline smoke test, synthetic draw | Draws fail | Automatic return to the previous release; the change freeze prevents this on race mornings |
| Database unreachable | `/health/ready` | Errors until it is back | Infomaniak restores the single node, or we restore from backup; the TD's client retries with the same `Idempotency-Key`, so a lost response never becomes a second draw |
| Database fails during a draw | Exception handler | 503 with a `failure_id`, no draw stored | The failure is in `draw_failures`, or in the spool file and the logs if the database is the problem; replayed automatically; SMS to on-call |
| Randomness beacon (drand) unreachable | `beacon` monitor, 503 on the request | No draw is made; the New draw page offers "Draw with dice instead" | Retry once. If drand is still down, the TD draws online with witnessed dice: an ordinary six-sided die rolled 15 times in front of the jury, typed twice, with the witnesses and a reason (`POST /draws/dice`, same start list, once, within 15 min). The draw is labelled "witnessed dice"; the `beacon` monitor alerts support. Only if the server itself is not usable does the TD switch to the offline backup |
| Data centre outage | External monitor | Service down | Offline backup on the day; restore in the other Swiss region from the object-storage copy (RTO 4 h, RPO 24 h) |
| Venue internet down | TD | API unreachable from the venue | Offline backup on the TD laptop; upload within 24 h |
| Laptop dead too | TD | Nothing electronic | Bag draw with numbered tokens and two witnesses; entered later as `source = manual` with the signed form scanned |

**The rule for the TD:** if the online system is not usable at T−15 min, switch to the backup
laptop. Do not wait for a fix.

The backup is `fis-draw-offline.html` (download it from `/app/offline/fis-draw-offline.html`), a single file on the TD laptop and a USB stick. It runs a
ceremony with the same algorithm as the online draw (shared `draw-core` package, checked against the same test
vectors in CI) and the same screens (shared `ui` package: the same New draw page, START button and draw page, so
an official learns one app): lock the start list and read out its fingerprint, two team captains roll an ordinary
six-sided die 15 times in front of the officials, one press; a large clock shows the laptop time and stops at the press. It prints the start order and the evidence with signature lines, with every
timestamp, the dice, the seed and a QR code, and saves a `.fisdraw.json` file. Back online,
`POST /draws/offline` recomputes the whole draw from that file and refuses it on any difference.

**Race-day procedure for the TD, in short** (the full procedure for officials is
[docs/TD-guide.md](docs/TD-guide.md)):

1. Day before: compare the SHA-256 of `fis-draw-offline.html` on the laptop and the USB stick with
   the published one; check the TD's login works.
2. T−60 min: sign in at the venue and run a test draw (`mode: test`) with the real start list.
3. T−15 min: decide. Online works: stay online. Not usable: switch to the offline backup, and do not
   go back online for this draw.
4. Draw time: press START once. Online, confirm on screen that the draw arrived (acknowledge);
   offline, print the start order and save the `.fisdraw.json` file.
5. Within 24 h of an offline or manual draw: upload it with Import offline draw (an admin with a
   reason, if an online draw was already made).
