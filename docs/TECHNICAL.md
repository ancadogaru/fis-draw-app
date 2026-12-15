# Technical guide

How the FIS draw app works, for developers and auditors. The exact draw algorithm is in
[ALGORITHM.md](ALGORITHM.md); production hosting is in [DEPLOYMENT.md](../DEPLOYMENT.md).

## Architecture

```mermaid
flowchart LR
    subgraph Venue
        TD["TD browser<br/>online app /app/"]
        OFF["Offline backup<br/>one HTML file, no network"]
    end
    subgraph Server
        NGINX[nginx] --> API["Laravel API<br/>PHP-FPM"]
        SCHED["Scheduler<br/>monitors, spool replay,<br/>audit anchor"]
        API --> DB[("MySQL<br/>draws, results, audit trail,<br/>failures, monitoring")]
        SCHED --> DB
        API --> KEY[["Signing key<br/>ECDSA P-256"]]
        API --> SPOOL[["Failure spool<br/>storage/spool"]]
    end
    TD -- "HTTPS, token" --> NGINX
    OFF -. "draw file, imported later" .-> TD
    API -- "first round after the request" --> DRAND["drand quicknet<br/>League of Entropy"]
    SCHED -- "email / SMS" --> ONCALL["On-call support"]
    TEAMS["Teams, auditors"] -- "GET /draws/id and /verify" --> NGINX
    TEAMS -. "tools/verify.py" .-> DRAND
```

| Component | Path | Role |
| --- | --- | --- |
| API | `api/` (Laravel 12, PHP 8.4) | Draws, storage, signing, audit, monitoring. OpenAPI in `spec/openapi.yaml` |
| Draw engine | `api/app/Domain/Draw` | Canonical JSON, hashes, seed, random stream, ranking, groups, shuffle |
| Randomness | `api/app/Domain/Randomness` | drand beacon behind `RandomnessBeacon`, and `Dice` |
| Services | `api/app/Services` | `DrawService` (online and dice fallback), `OfflineImportService`, `ManualDrawService`, `DrawWriter`, `DrawVerifier`, `DrawAcknowledger`, audit, failures, monitoring |
| Persistence | `api/app/Repositories` | Interfaces; only the implementations talk to the database |
| draw-core | `frontend/packages/draw-core` | The same engine in TypeScript, used by both apps |
| ui | `frontend/packages/ui` | Screen parts both apps are built from |
| Online app | `frontend/apps/online` | Vue 3, served at `/app/` |
| Offline app | `frontend/apps/offline` | Vue 3, built into one HTML file |
| Verifier | `tools/verify.py` | Independent check, Python standard library only |

Three implementations of the algorithm (PHP, TypeScript, Python) must reproduce
`spec/test-vectors.json` byte for byte; CI checks all three.

## Draw flow (online)

```mermaid
sequenceDiagram
    participant TD as TD (online app)
    participant API
    participant D as drand
    participant DB as Database
    TD->>API: POST /draws with start list, rule set, Idempotency-Key
    API->>API: normalise list, resolve rule set, one official draw check, dry run
    API->>API: press time t, round = first drand round after t
    API->>D: wait for that round, up to 10 s, several relays
    D-->>API: randomness, signature
    API->>API: seed, shuffle, sign the evidence
    API->>DB: draw, results and audit event in one transaction
    API-->>TD: draw, acknowledged false, not public
    TD->>API: POST /draws/{id}/acknowledge
    Note over API,DB: Now public. Who confirmed is in the audit trail.
```

1. **Inputs are fixed first.** The start list is normalised and hashed (`start_list_hash`), the
   rule set resolved and hashed (`rule_set_hash`). A dry run with a fixed seed refuses a rule set
   the list breaks (for example a tie under `reject`) before any randomness is spent.
2. **The press picks the round.** `drawn_at` is the server time the request arrived. The round is
   the first drand quicknet round published after it (`floor((t - genesis) / 3) + 2`), so nobody
   knew it at the request. The time is recorded, never part of the seed.
3. **Seed.** `SHA-256("FIS-DRAW-v2" || start_list_hash || rule_set_hash || randomness || uint64_be(round))`.
   Nothing the server chooses goes into it. There is no server secret or commitment.
4. **Shuffle.** A SHA-256 counter stream, unbiased `uniform(n)` by rejection sampling,
   Fisher-Yates within each group. Ranking, tie handling and groups: [ALGORITHM.md](ALGORITHM.md).
5. **Write.** `DrawWriter` signs the evidence and writes the draw, its results and the audit event
   in one transaction. The client sees success only after commit.
6. **Confirm.** An online draw starts `acknowledged: false` and answers 404 to anyone who cannot
   draw, until its creator (or an admin) confirms it.

A lost response never becomes a second draw: a retry with the same `Idempotency-Key` and body
returns the stored draw (`replayed: true`); the same key with another body is a 409. The online
app keeps unanswered requests and offers to resend them.

**One official draw per competition.** An official draw with a FIS codex is refused if the codex
already has a completed official draw in the same FIS season (1 July to 30 June). A redraw is
`POST /draws/{id}/supersede`: admin only, with a reason; both draws stay public.

## Randomness: drand and dice

| Source | Used for | `external_randomness` | Round |
| --- | --- | --- | --- |
| drand quicknet (chain `52db9ba7…e971`, 3 s period) | Online draws | drand `randomness` = SHA-256(signature) | drand round |
| Dice | Offline draws, and online draws when drand is down | SHA-256(`"DICE:"` + 15 digits 1 to 6) | 0 |

- `DrandBeacon` tries each relay in `config/draw.php` (api, api2, api3.drand.sh, drand.cloudflare.com),
  3 attempts, 3 s timeout each, and checks `randomness = SHA-256(signature)`. It does not check the
  BLS signature against the League of Entropy public key; anyone can do that against the public
  drand API, and the draw page links each round.
- 15 rolls of a six-sided die give 6^15 (about 39 bits).
- **Online dice fallback.** If drand is unreachable, `POST /draws` stores nothing, records a
  failure (stage `randomness`) and answers 503 with `dice_fallback`: the failure id, 15 rolls,
  6 faces and an expiry 15 minutes later. `POST /draws/dice` then draws the **same** request
  (same body hash) with the dice, a reason and the witnesses. Only the official whose draw failed,
  only once (the fallback is marked used in the draw's transaction), before expiry. The draw is
  labelled `witnessed_dice` and links the failure. Re-sending the same dice after a lost answer
  returns the stored draw.
- The beacon is swappable (`RANDOMNESS_BEACON`); each draw stores the beacon's name and is always
  verified by that beacon. The stored evidence uses generic names (`external_source`, `external_chain`,
  `external_round`, `external_randomness`, `external_proof`; in the API `evidence.external.source`,
  `chain`, `round`, `randomness`, `proof`). To add a beacon: implement `RandomnessBeacon` (round
  timing, fetch, and `verify()` of a round's proof), register it in `RandomnessBeacons::fromConfig()`,
  add its proof check to `BEACON_PROOF_CHECKS` in `tools/verify.py` and an entry to `BEACONS` in
  `frontend/apps/online/src/domain/beacons.ts`, then set `RANDOMNESS_BEACON`. Nothing else changes:
  not the seed, the database, the API or older draws.

## Verification

Each draw has a `verification` level:

| Level | Draw | What it proves |
| --- | --- | --- |
| `reproducible` | Online, drand | Order recomputable from the evidence; randomness unknown at the request |
| `witnessed_dice` | Online, drand down | Recomputable; dice rolled before witnesses; one entry per failure |
| `offline` | Offline app, imported | Recomputable; list locked and hash read out before the dice |
| `manual` | Bag draw, entered later | Nothing cryptographic; the signed paper is the evidence |

Three independent checkers recompute the same things: start list hash, rule set hash, the
randomness (drand: SHA-256 of the signature; dice: SHA-256 of the rolls), the seed and the whole
start order. The server also checks the signature.

- `GET /draws/{id}/verify`: server-side (`DrawVerifier`).
- The online draw page's **Verify** button: recomputes in the browser with draw-core.
- `python3 tools/verify.py --url https://<host>/draws/<id>`: no dependencies, run by anyone.

## Audit trail and immutability

- **Draws are append-only, in three layers:** no update or delete routes; models with the
  `Immutable` trait refuse updates and deletes; database triggers refuse them too. The only
  allowed changes on a draw are `completed → superseded` and `acknowledged false → true`.
  Results and audit events can never change.
- **Hash-chained audit trail.** Every action (draw created, created with dice, imported,
  manual, superseded, acknowledged, rule set published, token issued) appends an event in the same transaction as the
  action. `row_hash = SHA-256(prev_hash || canonical JSON of the event)`, starting from 64 zeros.
  `php artisan audit:verify` walks the chain; the `audit_chain` monitor runs the same check.
  `audit:anchor` copies the chain head hourly to write-once storage (S3 Object Lock in
  production), so rewriting the whole chain would show against the anchors.
- **Failures are recorded.** Every draw attempt that does not commit is written to the failures
  store with its stage (`randomness`, `persist`, …), user, request id and request hash. If the
  database is what failed, the record goes to `storage/spool/failures.jsonl` and stderr, and the
  scheduler moves it into the database every minute once it is back.
- Admins see the audit trail, incidents and failures on the Operations page
  (`GET /operations`, `GET /audit-events`).

## Signing

`DrawWriter` signs a bundle of the evidence with ECDSA P-256 over SHA-256 (`Signer`): id, mode,
source, verification, times, algorithm, both hashes, randomness source, round and value, seed,
start order (FIS codes) and `supersedes_draw_id`, as canonical JSON. The draw carries the
signature and a key id (first 16 hex characters of SHA-256 of the public key). The public key is
at `GET /signing-key`. The signature proves the record came from the server unchanged; fairness
comes from the seed, not from the signature. The key is a PEM file generated on first use under
`storage/app/keys` (path in `SIGNING_KEY_PATH`); a KMS or HSM could replace `Signer` later.

## Offline backup and import

The offline app is the online New draw page plus a **Dice** card, built from the same `ui`
components and draw-core, as one HTML file that runs from disk with no network and autosaves
to IndexedDB. Its steps, each logged with the laptop time in an event log:

1. **Lock** the start list and rule set (dry run first). The first 16 characters of the start
   list hash are shown to read out and write on the board before the dice.
2. **Dice:** 15 rolls of a six-sided die, typed twice; both entries must match.
3. **START:** seed with round 0, draw. A second press is refused.
4. **Save the draw file** (`*.fisdraw.json`, format `fis-draw-offline/2`), then print. The
   printout carries a QR code with the format, codex, laptop time, seed and file hash.

`POST /draws/offline` trusts nothing in the file. It recomputes the file hash (canonical JSON
without `export_hash`), checks the start list is canonical, both hashes, the seed from the dice
and the full start order, and refuses the file with every reason on any difference. The file is
kept under `storage/app/offline-exports`. The laptop time is recorded as `drawn_at` only; it is
not trusted for anything.

If the competition already has an official online draw, **confirmed or not**, only an admin with a
reason can replace it; the reason is prefixed `[connection_lost]` (never confirmed) or
`[admin_override]` (confirmed). Otherwise an official could see the online result, leave it
unconfirmed and import an offline draw with dice of their choosing. The upload must be the `.json`
export (at most 2 MB), and the protocol scan a PDF, JPEG or PNG. Every replacement emails and texts all alert recipients, with no deduplication, so
a claimed lost connection cannot quietly hide an unwelcome result. The confirm and the import
lock the same row, so only one of them wins.

## Monitoring and alerting

The scheduler runs `monitors:check` every 30 seconds:

| Monitor | Fails when | Severity | Failures before alert |
| --- | --- | --- | --- |
| `database` | the database does not answer | critical | 2 |
| `beacon` | drand's latest round cannot be fetched | warning | 2 |
| `draw_failures` | an official draw failed in the last 10 minutes | critical | 1 |
| `audit_chain` | the chain does not verify | critical | 1 |
| `spool` | the failure spool is not empty | warning | 2 |

A failing monitor opens one incident (a unique index makes a second open one impossible). Each
recipient gets one "opened" message per channel, one reminder after 30 minutes if nobody
acknowledged it, and one "resolved" message after 3 passing checks. Email goes through Laravel
mail (Mailpit locally); SMS goes to a log channel locally, a provider in production. External
uptime checks and log alerts are in DEPLOYMENT.md, section 4.

## Access

Users sign in with email and password (`POST /auth/token`, 10 tries a minute) and get a 12-hour
Sanctum token. Roles: `official` (draw, import, confirm own draws), `admin` (also supersede,
publish rule sets, Operations, audit trail), `viewer` (read). Confirmed official draws are public
without a token; test draws never are. Published rule sets are read-only: a change is a new version.

Each account can start 10 draws a minute (online, dice, offline import, manual, supersede; 429
beyond), because an online draw holds a PHP worker while it waits for the drand round. Public draws
carry only the fields the API knows: unknown request fields, top-level or per athlete, are dropped,
and officials appear by name, never by email. Production nginx sends HSTS; `/docs` has its own
Content-Security-Policy and loads Swagger UI pinned with Subresource Integrity.

## CI checks

`.github/workflows/ci.yml` runs on every pull request to `develop`, `staging` and `main`, and
before every deploy; a failing job stops the deploy.

| Job | Checks |
| --- | --- |
| PHPStan | Larastan, level 6 (`api/phpstan.neon`) |
| PHP CS Fixer | Code style (`api/.php-cs-fixer.dist.php`) |
| API tests | PHPUnit on MySQL 8.4 (triggers need it): Unit (one test class per class), Feature (HTTP API, OpenAPI conformance of every response), Conventions (test per class, enums in their domain, descriptive names), uniformity (chi-square over 70,000 draws) |
| Frontend | `tsc`/`vue-tsc`, ESLint (descriptive names), Vitest (draw-core runs the shared test vectors), build of both apps |
| Independent verifier | `tools/verify.py` against `spec/test-vectors.json`, `tools/check_names.py` |

Deploys: a push to `develop` (to the dev server) or `staging` deploys there (`deploy.yml`); production is a manual,
confirmed run from `main` (`deploy-production.yml`). Details in DEPLOYMENT.md, section 2.
