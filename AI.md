# AI.md

How AI was used to build this service, where it was wrong or suggested something that was
rejected, and how that was caught. Kept as a running log during the build, not written at the end.

## Tools

| Tool | Used for |
| --- | --- |
| Claude (Opus 5.5) in claude.ai projects | The implementation plan, the race-day procedure for Technical Delegates, design discussion |
| Claude Code (Opus 5.5) | Writing the code, tests, OpenAPI file, Docker setup and these documents, running the tests |

Every design decision went through a discussion first (seed construction, audit storage, the
frontend split, the offline app, tie rules), and the plan was agreed before any code was written.

## Coding rules the AI must follow

Set by the project owner. Every change, by a person or an AI, is checked against these.

1. **No magic strings or numbers.** A value with a meaning (a mode, status, role, audit action,
   monitor key, severity, limit, timeout) is a backed enum or a named constant on the class that owns it. Enum columns are cast to their enum on the model, and validation uses
   `Enum::rule()`. A new value is a new enum case, never a new string literal.
2. **SOLID.** In this codebase that means:
   - *Single responsibility*: small services that do one thing (`DrawWriter` writes, `OfficialDrawGuard`
     guards, `AlertSender` sends); controllers only translate HTTP.
   - *Open/closed*: a new randomness source, storage backend or seeding type is a new class or enum
     case, not an edit to the code that uses it.
   - *Liskov*: every implementation honours its interface's contract; the tests of a service run
     against any implementation.
   - *Interface segregation*: one repository per store (`DrawRepository`, `AuditEventRepository`, ...),
     not one large data-access class.
   - *Dependency inversion*: services and controllers depend on interfaces (`RandomnessBeacon`,
     `App\Repositories\*`, `Database`), bound in `AppServiceProvider`; nothing outside
     `app/Repositories/Eloquent` queries the database.
3. **No duplicated code.** Logic that appears twice moves to one place: a shared trait
   (`RuleSetRules`), a helper (`ApiFormat`), an enum method (`Role::abilities()`), a gate
   (`can:administer` on routes instead of a check in each action). Copy-paste is a review failure.
4. Every class has its own unit test class (`tests/Conventions/UnitTestPerClassTest` enforces it).
5. **Code lives in the domain it belongs to.** An enum, value object or exception sits next to the
   classes of its domain (`App\Domain\Draw\DrawStatus`, `App\Domain\Monitoring\HealthState`,
   `App\Domain\Access\Role`, `App\Domain\Audit\AuditAction`), never in a folder grouped by kind such as
   `app/Enums`. Shared helpers for enums are in `App\Domain\Concerns`. Enforced by `tests/Conventions/EnumsInDomainTest`.
6. **One app to learn.** The online app and the offline backup are built from the same screen parts
   (`frontend/packages/ui`) and the same draw engine (`frontend/packages/draw-core`). A change to a
   screen both apps show is made once, in the shared package; an app keeps only what is really its own
   (online: sign-in, drand, confirm; offline: lock and dice, save file).
7. **Names say what they hold.** No one- or two-letter variables (`$a`, `$e`, `$rs`, `w`, `x`): an athlete is
   `$athlete`, a caught exception `$exception`, a comparator's two sides `$athlete1` and `$athlete2`. `id` is the only
   short name allowed; `_` marks a parameter that is not used. Enforced in PHP by
   `tests/Conventions/DescriptiveNamesTest`, in the Python verifier by `tools/check_names.py`, and in TypeScript and Vue by ESLint's `id-length` rule (`pnpm lint`).

## Where the AI was wrong, or was overruled

| What was suggested or produced | What was wrong | How it was caught | What was done | Commit |
| --- | --- | --- | --- | --- |
| Seed = SHA-256(timestamp + server random value + start-list hash), the idea in the brief | The server picks the random value, so a dishonest operator can generate many and keep the order they like; the published evidence looks the same either way. The timestamp adds about 10 bits and is recorded by the same server | Asking "what stops the server from retrying?" during planning | Commit-reveal: publish SHA-256(secret) before the window, then mix in the first drand round after the press. The press time is recorded but never part of the seed | Ceremony commit |
| `random_int(0, n-1)` or `hash % n` for the shuffle | `random_int` cannot be reproduced from a seed; `% n` on a hash has modulo bias | Review of the shuffle against the "anyone can recompute it" requirement | SHA-256 counter stream with rejection sampling; a test proves the uniformity test fails on the classic broken shuffle | Draw engine commit |
| 64-bit unsigned words for the random stream | PHP integers are signed 64-bit, so the rejection threshold silently overflows | Writing the PHP version next to the JavaScript and Python ones | 32-bit words, exact in all three languages | Draw engine commit |
| A separate audit container, and an alerter inside the app for downtime | Both fail together with what they guard | Asking what happens when the database or the app is the thing that is down | Audit stays in MySQL with triggers, a hash chain and hourly anchors; downtime is watched from outside (uptime service) | Plan |
| The plan said audit events are written by a separate database user **and** in the same transaction as the draw | A second database user means a second connection, so the two cannot share a transaction | Implementing `AuditLogger` | Same transaction (a draw without its audit event must be impossible); UPDATE and DELETE refused by triggers; tampering by someone who drops the triggers is caught by `audit:verify` and the anchors. A test drops the trigger, edits a row and expects `audit:verify` to fail | Audit commit |
| `GET /draws/{id}` returning the model as stored, the 201 body built from memory | MySQL JSON columns reorder object keys, so the 201 body and the later GET differed | The test that asserts GET returns exactly what POST returned | The 201 response is read back from the database | API commit |
| Eloquent saving `timestamp(6)` columns | The default date format drops microseconds, so the signed `created_at` no longer matched the stored one and every signature failed to verify | The signature test, which verifies with the published public key | `$dateFormat = 'Y-m-d H:i:s.u'` on the models with microsecond columns | Audit commit |
| Storing the offline official time with `Carbon::parse('…+01:00')` | The wall-clock time was stored as if it were UTC: an hour off | The import test comparing `drawn_at` with the race-clock time | Convert to UTC before storing | Ceremony commit |
| The failure recorder refusing to write while a transaction was open | Too strict: in the tests (and any caller inside a transaction) every failure went to the spool file instead of the table | The failure tests looking for the `draw_failures` row | Removed; callers record after their transaction has rolled back | Ceremony commit |
| Unquoted descriptions with commas in `openapi.yaml` | Not valid YAML flow mappings, so the spec did not parse | The conformance test that loads the spec and validates every response | Quoted | API commit |
| A second `Http::fake()` in a test to simulate drand being down | Laravel keeps the first matching stub, so the test still got a working drand and a 201 | The test failed with 201 instead of 503 | One fake with a switch (`$drandDown`) | API commit |
| Tie tests with points that were not next to each other in the ranking | The test was wrong, not the engine: athletes given 50 points ranked last, so no boundary tie happened | Failing test, then reading the ranking it produced | Test data fixed; the engine was unchanged | Draw engine commit |
| String literals for modes, statuses, roles, audit actions and monitor keys throughout the code | Magic values: a typo compiles, and adding a value means hunting for every copy | Owner review ("don't use magic numbers in code, use Enums or VOs") | backed enums (now in their domains, rule 5), cast on the models, used in validation; limits and timeouts became named constants. Rule 1 above | Enums commit |
| Services and controllers querying Eloquent directly; drand called by name in the draw service | Bound to MySQL/Eloquent and to drand | Owner review ("I don't want to depend on drand"; repositories, option 2) | `RandomnessBeacon` interface with drand as one implementation; repository interfaces with Eloquent implementations | Beacon and repository commits |
| The same validation, admin checks, alert delivery and immutability trigger written in several places | Duplicated code drifts apart | Owner review ("avoid code duplication") | One rule-set validation trait, route gates, one `deliver()`, one trigger definition. Rule 3 above | Enums commit |
| A server secret with a published commitment (SHA-256) mixed into every seed, online, in the dice fallback and in the offline app, plus a 10-minute window and "reopen with a new commitment" offline | Too complex for what it adds: the randomness already comes from outside the server (a drand round nobody knew at the request, or dice rolled in front of all the officials) | Owner review ("remove it entirely, it is too complex; dice are rolled in front of all the officials so they are random") | Secret, commitment, window and reopen removed everywhere; the seed is start list + rule set + drand round or dice (domain `FIS-DRAW-v2`, offline file `fis-draw-offline/2`); the offline app still locks the list and reads out its fingerprint before the dice | Seed simplification commit |
| Backed enums grouped in `app/Enums`, apart from the code they describe | Grouped by kind instead of by domain: the draw's statuses lived away from the draw | Owner review ("the enums should be moved to the domain they belong to, not separated") | Moved to `App\Domain\Draw`, `Audit`, `Monitoring` and `Access`; rule 5 and a convention test | Domain enums commit |
| The offline TD typing the official (race) clock time after the press, with a reason when it was more than 60 s from the laptop clock | It confused testers and adds nothing to the draw: the time was never part of the seed | Owner review ("I don't understand this part... let's remove it") | Removed; the press time is the laptop clock, shown on a large running clock that stops at the press | Offline simplification commit |
| The offline app with its own screens: three steps (start list, dice and press, protocol), a TD and witness form, a two-step tick-then-press control and a typed NEW to start over | Officials would have to learn two apps for the same job | Owner review ("I don't want an official to learn 2 apps"; "they should be almost identical in UI") | A shared `ui` package (header, competition and start list cards, notices, dice inputs, clock, START, start order card) used by both apps; the offline app now has the online New draw page plus the lock-and-dice card, the same START, and the online draw page with Save file in place of Confirm | Shared UI commit |
| The draw engine trusting the rule set it is given: `SortOrder::from()` and `TiePolicy::from()` on values only the HTTP request validated | A rule set from an offline file (or a fixture file) with a missing or unknown seeding order, tie policy or group order crashed the import with a 500 instead of a clear refusal; fixtures were not checked at all for those fields | Owner review ("what if some of these values are not from enum or missing, how is the system behaving?"); a test reproduced the 500 | `RuleSet::resolve()` refuses every unknown value naming the field, `RuleSet::check()` refuses a rule set that is not in resolved form, and the engine runs it before drawing (422). The TypeScript `resolveRuleSet` does the same; tests in PHP and TypeScript | Rule set validation commit |
| One- and two-letter variable names throughout the PHP and TypeScript code (`$a`, `$e`, `$x`/`$y` in comparators, `w` for a test wrapper) | The reader has to work out what each one holds | Owner review ("avoid var names like $a"; "use $athlete1 and $athlete2") | Every one renamed (about 900 places in PHP, 350 in TypeScript and Vue) with a scope-aware rename that refuses a name already in use; rule 7, a PHP convention test and ESLint `id-length` keep it that way | Descriptive names commit |
| `fis:import --api` calling `GET /athletes` on the FIS API, with field names guessed from the documentation | That endpoint is not public (it answers 401 without a login); the public API offers the points lists only as ZIP data feeds | Checking every requirement against the live API documentation | `--api` downloads `/data-feeds/fis-points-lists/normal/{sector}/download` and reads its tab-separated files (`App\Services\FisApi`), checked against a real list; the test uses a small ZIP in the same format | FIS import commit |
| drand's own words in the stored evidence (`external_signature`, `chain_hash`, `signature` in the API), and an immutability trigger that did not freeze the randomness source, chain or proof | Switching beacons would have meant drand-named fields for another beacon, and those three columns could be changed by direct SQL | Owner review ("the concepts need to be generic so that we can switch anytime") | Generic names (`external_proof`; API `chain`, `proof`), data moved by a migration that also recreates the trigger with the three columns; the Python verifier and the online app look up the proof check by `source`. A draw stored before the migration was verified after it (signature, beacon proof, seed, order) | Generic beacon commit |

## Not yet verified

- drand was not reachable from the build environment. The tests fake drand responses
  (with `randomness = SHA-256(signature)` as drand defines it); a real round is exercised only
  when the stack runs with internet access.
- `docker compose up` could not be run end to end in the build environment (the Alpine package
  mirror was blocked); it has to be checked on a developer machine and in CI.

## Written or changed by hand

_To be filled in as the code is reviewed._
