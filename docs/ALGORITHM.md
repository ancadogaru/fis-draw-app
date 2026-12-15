# Draw algorithm `fisher-yates-sha256-v1`

This is the specification that the PHP API (`api/app/Domain/Draw`), the TypeScript `draw-core`
package and the Python verifier (`tools/verify.py`) implement. `spec/test-vectors.json` holds
reference inputs and outputs; all three implementations must reproduce them byte for byte.
Any change to a step below needs a new algorithm name.

## 1. Canonical start list and `start_list_hash`

Each athlete is reduced to:

```json
{"birth_year":2003,"fis_code":"6545810","name":"BRENNER Lukas","nation":"USA",
 "seeding":{"fis_points":"0.73"}}
```

- `fis_code` is a string of digits; `name` is trimmed; `nation` is upper case.
- The seeding types are defined by `App\Domain\Draw\SeedingType` (today `fis_points`, `wc_points`,
  `wcsl_points`, `rank`; `GET /seeding-types` lists them). Points are decimal strings with exactly
  two fractional digits, rounded half away from zero. `rank` is an integer.
- Only values that are present are kept, sorted by key. An athlete without any value has no
  `seeding` key at all. So adding a new seeding type never changes the hash of an existing start list.
  Floats never appear, so every language serialises the same bytes.
- The list is sorted by `fis_code` (byte order), so the order the athletes were sent in cannot
  influence anything.

`start_list_hash = SHA-256(JCS(list))`, where JCS is the JSON Canonicalization Scheme (RFC 8785):
keys sorted, no whitespace, strings escaped as in `JSON.stringify`.

## 2. Rule set and `rule_set_hash`

The resolved rule set is stored with every draw:

```json
{"version":1,"name":"Request groups","seeding_field":"fis_points","seeding_order":"asc",
 "tie_policy":"fis","unseeded":"last_group",
 "groups":[{"from":1,"to":7,"order":"random"},{"from":8,"to":15,"order":"random"},
           {"from":16,"to":null,"order":"random"}]}
```

- `seeding_field`: `fis_points` (default), `wc_points`, `wcsl_points` or `rank`.
- `seeding_order`: `asc` (lower is better) by default for `fis_points` and `rank`, `desc` for
  `wc_points` and `wcsl_points`.
- `groups`: contiguous rank ranges starting at 1; only the last may be open (`to: null`). If the
  last group given has a `to`, an open `random` group is appended for everyone after it.
  `order` is `random`, `by_seeding` (best first) or `reverse_seeding`.
- `tie_policy`: see step 5.

`rule_set_hash = SHA-256(JCS(rule_set))`.

## 3. Seed

```
seed = SHA-256( "FIS-DRAW-v2"                        11 ASCII bytes
              || start_list_hash                     32 bytes
              || rule_set_hash                       32 bytes
              || external_randomness                 32 bytes
              || uint64_be(external_round) )          8 bytes
```

- Nothing the server chooses goes into the seed: the randomness is either a public beacon round
  nobody knew at the request, or dice rolled in front of the officials. (Version 1 also mixed in a
  server secret with a published commitment; it was removed as needless complexity.)
- `external_randomness`: the `randomness` of a drand quicknet round
  (chain `52db9ba7…e971`, `randomness = SHA-256(signature)`) and `external_round` its round
  number. Online, the round is the first one published after the request (`POST /draws`), so
  nobody could know it when the draw was requested. Offline, `external_randomness = SHA-256("DICE:" || rolls)`
  for 15 rolls of an ordinary six-sided die typed in order (each 1 to 6, for example
  `316254162534126`; 6^15, about 39 bits), and `external_round = 0`.
- When the beacon cannot be reached, `POST /draws` fails with 503, stores nothing, and answers with
  `dice_fallback` (the failure id, the number of rolls and die faces, the deadline). The official rolls dice in
  front of the jury and sends the same request again to `POST /draws/dice` with the rolls, the
  witnesses and a reason. The seed is computed as offline (dice randomness, round 0). Only the official whose draw failed, only that exact request, once, within
  15 minutes; the draw is labelled `witnessed_dice` and the audit trail records who, why and the failure.
- The beacon sits behind an interface (`App\Domain\Randomness\RandomnessBeacon`); drand is the one
  in use (`RANDOMNESS_BEACON=drand`). Each draw stores the beacon's name in `external.source`, and is
  always checked by that beacon, so changing the beacon later does not affect existing draws.
- The evidence names only what every beacon has (`App\Domain\Randomness\BeaconRound`):
  `external.source` (which beacon), `chain` (which chain or network of it), `round`, `randomness`
  (the 32 bytes that go into the seed) and `proof` (the beacon's own evidence; for drand the BLS
  signature, with `randomness = SHA-256(proof)`). The seed uses only `randomness` and `round`, so a
  new beacon needs no new algorithm version.
- No timestamp is part of the seed. The press time is recorded, never mixed in.

## 4. Random stream

```
block_k = SHA-256(seed || uint32_be(k))      k = 0, 1, 2, ...
```

Each block gives eight unsigned 32-bit big-endian words, used in order.

`uniform(n)` for `1 ≤ n ≤ 2^32`: let `limit = floor(2^32 / n) * n`; take words until one is
below `limit`, and return `word mod n`. Rejecting the top of the range removes modulo bias.
32-bit words keep the arithmetic exact in PHP (signed 64-bit integers), JavaScript (doubles)
and Python.

`shuffle(list)` is Fisher-Yates: for `i` from `len-1` down to `1`, swap `list[i]` with
`list[uniform(i + 1)]`.

## 5. Ranking and groups

The stream is consumed in this order: tie blocks during ranking, then the groups, first to last.

1. **Ranking.** Athletes with a value in `seeding_field` are seeded. Sort them by that value in
   `seeding_order`; under `tie_policy: fis` (when the field is not `fis_points` itself) then by
   FIS points ascending, missing last; then by `fis_code`. Under `fis` and `draw_tie`, each run
   of athletes equal on every sort key except `fis_code` is shuffled with the stream, in ranking
   order. Ranks are 1, 2, 3, … Unseeded athletes follow, by `fis_code`.
2. **Groups.** Walk the groups in order with a cursor over the seeded athletes. A group ends at
   rank `to` (or at the last seeded athlete). If the athletes at ranks `to` and `to + 1` have the
   same seeding value:
   - `fis` and `extend_group`: the group extends to every athlete with that value, and the next
     group starts after it (FIS rule: extend the group, then FIS points, then draw).
   - `draw_tie`: the group is cut at `to`; the tie block was already shuffled in step 1, so the
     draw decides who moves up.
   - `reject`: no draw; the API answers 422 and the official resolves the tie first.

   Unseeded athletes always join the last group. Empty groups are dropped.
3. **Order within groups.** `random`: sort the members by `fis_code`, then shuffle.
   `by_seeding`: rank order. `reverse_seeding`: reverse rank order. Start orders are numbered
   from 1 across the groups in order.

## What the evidence proves

| Draw | `verification` | Proves |
| --- | --- | --- |
| `POST /draws` | `reproducible` | Anyone can recompute the order from the evidence. The randomness is the first drand round published after the request arrived (`round_after(request time)`), so it was unknown at the request. A second official draw for the same codex in a season is refused; a redraw is an admin supersede with a public reason. |
| `POST /draws/dice` | `witnessed_dice` | The beacon was unreachable (the recorded failure is linked). The dice were rolled in front of the named witnesses and are the only randomness; one entry per failure, so there is no retrying for a better order. Recomputable like any other draw. |
| Offline | `offline` | The start list and rule set were locked and their fingerprint read out before the dice were rolled in public; the dice are the only randomness; recomputed by the server on import. |
| Manual | `manual` | Nothing cryptographic; the signed paper protocol is the evidence. |

Check a draw yourself: `python3 tools/verify.py --url https://<host>/draws/<id>`.
