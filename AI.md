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

## Not yet verified

- `php artisan fis:import --api` follows the field names of the FIS public API documentation,
  but the build environment could not reach `api.fis-ski.com`. The committed fixture
  (`api/database/fixtures/fis-athletes.json`) is sample data in that shape with fictional names.
- drand was not reachable from the build environment either. The tests fake drand responses
  (with `randomness = SHA-256(signature)` as drand defines it); a real round is exercised only
  when the stack runs with internet access.
- `docker compose up` could not be run end to end in the build environment (the Alpine package
  mirror was blocked); it has to be checked on a developer machine and in CI.

## Written or changed by hand

_To be filled in as the code is reviewed._
