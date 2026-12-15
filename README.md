# FIS draw app

A small service that draws race start orders within seeded groups and stores every draw
immutably, with the evidence anyone needs to recompute it.

## Quick start

Requires Docker (Docker Desktop on Windows or macOS).

```sh
docker compose up
```

This is for local development only. Compose builds the app image from your checkout on each
`docker compose up` (cached after the first build), so your code changes are picked up. The servers
do not use Docker: each deploy builds a release once in GitHub Actions and installs it on the server
(see [DEPLOYMENT.md](DEPLOYMENT.md), section 2).

- API: http://localhost:8080 (`POST /draws`, `GET /draws/{id}`)
- OpenAPI: http://localhost:8080/openapi.yaml, browsable at http://localhost:8080/docs
- Health: http://localhost:8080/health/ready
- Alert emails (Mailpit): http://localhost:8025

The first start runs the migrations, imports the example athletes and creates two demo users
(`php artisan users:seed-demo`, refused when `APP_ENV=production`):

| User | Role | Password |
| --- | --- | --- |
| `admin@fis-draw.local` | admin (can also supersede draws) | `password123!#` |
| `official@fis-draw.local` | official (can draw) | `password123!#` |

Example rule sets are loaded from `api/database/fixtures/rule-sets/*.json`, one file per rule
set, with `php artisan rule-sets:load-fixtures` (also refused in production). Running it again
skips unchanged files and publishes a changed file as a new version, because a published rule
set is read-only. Add a file there to try other group rules; `--path=` loads another folder or file.

Get a 12-hour token:

```sh
curl -X POST http://localhost:8080/auth/token -H "Content-Type: application/json" \
  -d '{"email":"official@fis-draw.local","password":"password123!#"}'
```

```sh
curl -X POST http://localhost:8080/draws \
  -H "Authorization: Bearer <token>" -H "Content-Type: application/json" \
  -H "Idempotency-Key: demo-1" \
  -d '{"mode":"test","athletes":[
        {"fis_code":"6545810","name":"BRENNER Lukas","birth_year":2003,"nation":"USA","fis_points":0.73},
        {"fis_code":"6558648","name":"KESSLER Marco","birth_year":2002,"nation":"USA","fis_points":1.95}]}'
```

The draw mixes a public drand beacon round into the seed, so the API needs outbound HTTPS to
`api.drand.sh` (or one of the other relays in `config/draw.php`).

## A lost response

A draw is stored before the response is sent, so a dropped connection never loses one. An online
draw starts with `acknowledged: false` and is not public (404 for anyone who cannot draw) until the
TD confirms on their screen that they received it: `POST /draws/{id}/acknowledge`. The TD's screen
recovers it by reloading `GET /draws/{id}` with their token, and a retried
request with the same `Idempotency-Key` returns the stored draw instead of drawing again.

If drand cannot be reached, nothing is drawn and the New draw screen offers **Draw with dice instead**:
the TD rolls an ordinary six-sided die 15 times in front of the jury, and types the rolls (twice), the witnesses and a reason. The draw is made once, from the same
start list, within 15 minutes, and is labelled "witnessed dice" on the draw page and the protocol.

The offline backup is one HTML file built from `frontend/apps/offline` (`pnpm --filter @fis-draw/offline build`,
or download it from http://localhost:8080/app/offline/fis-draw-offline.html). Open it from disk on the venue
laptop: it needs no network and autosaves in the browser. It looks and works like the online New draw page
(both apps are built from the shared `frontend/packages/ui` components). Lock the start list, read out its fingerprint,
roll an ordinary six-sided die 15 times (typed twice), press START once,
then print the start order and save the `.fisdraw.json` file for Import offline draw. New draw in the header
keeps the last draw stored in the browser and starts an empty one, as online.

If the connection is lost before the confirmation and the TD runs the offline backup, an admin
imports it with `supersede_reason`; the offline draw becomes official and supersedes the online draw
("[connection_lost]" if it was never confirmed, "[admin_override]" if it was). Without an admin and a
reason the import is refused, so an official cannot see the online result and swap in an offline draw
of their own. The replaced draw stays public, marked superseded, and support gets an alert every time.
Who confirmed and when is in the audit trail.

## Tests

```sh
cd api
composer install
cp .env.example .env && php artisan key:generate   # set DB_* to a MySQL 8.4 database
vendor/bin/phpunit
```

The suite needs MySQL, because immutability is enforced by database triggers and the tests
check them. There are three suites (`--testsuite Unit|Feature|Conventions`):

- **Unit**: one test class per class, at the mirrored path:
  `app/Services/DrawService.php` is tested by `tests/Unit/Services/DrawServiceTest.php`.
  Each test class names its class with `#[CoversClass]`.
- **Feature**: the HTTP API end to end (controllers, form requests, resources, OpenAPI conformance).
- **Conventions**: fails when a class in `app/` has no unit test at its mirrored path, or a unit
  test sits at a path with no class. Controllers, requests, resources, exceptions and models
  without behaviour are exempt, each with its reason in `tests/Conventions/UnitTestPerClassTest.php`.
  It also fails when an enum sits outside its domain (`tests/Conventions/EnumsInDomainTest.php`).

Static analysis and code style run in CI on every pull request and before every deploy, and
must pass:

```sh
composer stan      # PHPStan with Larastan, level 6 (api/phpstan.neon)
composer cs        # PHP CS Fixer, shows the diff (api/.php-cs-fixer.dist.php)
composer cs:fix    # apply the code style
```

The frontend (pnpm workspace in `frontend/`) has its own type check and tests:

```sh
cd frontend
pnpm install
pnpm -r typecheck
pnpm lint          # ESLint: descriptive names (AI.md rule 7)
pnpm -r test       # draw-core (with the shared test vectors), ui, online, offline
```

`tests/Unit/Domain/Draw/RandomStreamTest.php` holds the statistical tests: 70,000 draws of a group
of 7 (chi-square, 36 degrees of freedom, must stay under 67.99, the 0.999 quantile), all 24
orderings of a group of 4, and a check that the same test fails on a known-biased shuffle.

## Layout

| Path | What |
| --- | --- |
| `api/` | Laravel 12 API |
| `api/app/Domain/Draw` | The draw engine: canonical JSON, seed, random stream, groups, shuffle, and the draw's enums |
| `api/app/Domain/Randomness` | drand beacon and the dice (six-sided, 15 rolls) |
| `api/app/Domain/Access`, `Audit`, `Monitoring` | Roles and permissions, the audit trail, health monitors and alerts, each with its enums |
| `frontend/packages/draw-core` | The draw engine in TypeScript, used by both apps and checked against the same test vectors |
| `frontend/packages/ui` | The screen parts both apps are built from (header, competition and start list cards, clock, START, start order) |
| `frontend/apps/online` | The online app (Vue 3), served at `/app/` |
| `frontend/apps/offline` | The offline backup, built as one HTML file |
| `spec/openapi.yaml` | OpenAPI 3.1 description, validated against every response in the tests |
| `spec/test-vectors.json` | Reference draws that every implementation must reproduce |
| `docker/`, `docker-compose.yml` | nginx, PHP-FPM app, MySQL |
| `tools/verify.py` | Independent verifier in Python: recomputes a draw from its evidence |
| `docs/TECHNICAL.md` | Technical guide: architecture, randomness, verification, audit, signing, offline import, monitoring, CI |
| `docs/TD-guide.md` | Race-day draw procedure for the Technical Delegate (for officials, no technical knowledge needed) |

## Example data

`api/database/fixtures/fis-athletes.json` holds 40 example athletes (FIS code, name, nation,
birth year, FIS points); the names are fictional. It is imported on first start
(`php artisan fis:import`).

Real athletes come from the public FIS API (https://api.fis-ski.com/documentation/public).
It has no athlete search without a login, but it publishes every FIS points list as a ZIP
data feed that needs no token. `fis:import --api` downloads the list valid today and imports
the best athletes of one discipline and gender, with their FIS points:

```sh
docker compose exec app php artisan fis:import --api --discipline=GS --gender=M --limit=60
# --sector=AL (alpine) by default; --date=2026-12-01 for the list valid on another day
```

The FIS terms do not allow redistributing this data, so it is not committed; the fixture
stays fictional. The API allows 10 requests a minute, and an import is one.
