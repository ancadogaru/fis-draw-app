#!/usr/bin/env python3
"""Independent verifier for FIS draws (algorithm fisher-yates-sha256-v1).

Standard library only, so a team can run it without installing anything.

    python3 verify.py draw.json            # a draw as returned by GET /draws/{id}
    python3 verify.py --url https://.../draws/01J...
    python3 verify.py --vectors spec/test-vectors.json

It recomputes the start-list hash, rule-set hash, randomness, seed and the full
start order from the published evidence, and reports every mismatch.
"""
import argparse
import hashlib
import json
import struct
import sys
import urllib.request

DOMAIN = b"FIS-DRAW-v2"
# Mirrors App\Domain\Draw\SeedingType. Types found under "seeding" are kept even when
# they are not listed here; values are points (2 decimals) unless the type is an integer type.
SEEDING_FIELDS = ("fis_points", "wc_points", "wcsl_points", "rank")
INTEGER_FIELDS = ("rank",)


# --- canonical JSON (RFC 8785 for strings, integers, booleans, null) ---------

def canonical(value):
    if value is None or isinstance(value, bool):
        return json.dumps(value)
    if isinstance(value, int):
        return str(value)
    if isinstance(value, float):
        raise ValueError("floats are not allowed in canonical JSON")
    if isinstance(value, str):
        return json.dumps(value, ensure_ascii=False)
    if isinstance(value, list):
        return "[" + ",".join(canonical(item) for item in value) + "]"
    if isinstance(value, dict):
        keys = sorted(value.keys(), key=lambda key: key.encode("utf-16-be"))
        return "{" + ",".join(json.dumps(key, ensure_ascii=False) + ":" + canonical(value[key]) for key in keys) + "}"
    raise TypeError(type(value))


def sha256_hex(data):
    return hashlib.sha256(data if isinstance(data, bytes) else data.encode()).hexdigest()


# --- start list and rule set -------------------------------------------------

def points(value):
    # Two decimals, half away from zero, as PHP round() + number_format().
    from decimal import Decimal, ROUND_HALF_UP
    return str(Decimal(str(value)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP))


def normalize(athletes):
    out = []
    for raw in athletes:
        nested = raw.get("seeding") or {}
        seeding = {}
        for field in sorted(set(SEEDING_FIELDS) | set(nested)):
            value = raw.get(field, nested.get(field))
            if value is not None:
                seeding[field] = int(value) if field in INTEGER_FIELDS else points(value)
        athlete = {
            "fis_code": str(raw["fis_code"]),
            "name": str(raw["name"]).strip(),
            "nation": str(raw["nation"]).upper(),
            "birth_year": int(raw["birth_year"]),
        }
        if seeding:
            athlete["seeding"] = seeding
        out.append(athlete)
    return sorted(out, key=lambda entry: entry["fis_code"].encode())


def resolve_rule_set(rule_set, groups):
    rule_set = rule_set or {}
    field = rule_set.get("seeding_field", "fis_points")
    default_order = "desc" if field in ("wc_points", "wcsl_points") else "asc"
    groups = groups if groups is not None else rule_set.get("groups", [
        {"from": 1, "to": 7, "order": "random"},
        {"from": 8, "to": 15, "order": "random"},
        {"from": 16, "to": None, "order": "random"},
    ])
    resolved, expected = [], 1
    for index, group in enumerate(groups):
        from_rank = int(group.get("from", expected))
        to_rank = group.get("to")
        to_rank = None if to_rank is None else int(to_rank)
        if from_rank != expected:
            raise ValueError("groups must be contiguous")
        resolved.append({"from": from_rank, "to": to_rank, "order": group.get("order", "random")})
        expected = None if to_rank is None else to_rank + 1
    if not resolved or resolved[-1]["to"] is not None:
        resolved.append({"from": expected or 1, "to": None, "order": "random"})
    return {
        "version": 1,
        "name": str(rule_set.get("name", "Request groups")),
        "seeding_field": field,
        "seeding_order": rule_set.get("seeding_order", default_order),
        "tie_policy": rule_set.get("tie_policy", "fis"),
        "unseeded": "last_group",
        "groups": resolved,
    }


# --- seed and random stream --------------------------------------------------

def compute_seed(start_list_hash, rule_set_hash, external_randomness, external_round):
    data = (DOMAIN + bytes.fromhex(start_list_hash) + bytes.fromhex(rule_set_hash)
            + bytes.fromhex(external_randomness)
            + struct.pack(">Q", external_round))
    return hashlib.sha256(data).hexdigest()


def dice_randomness(digits):
    return sha256_hex("DICE:" + digits)


class Stream:
    def __init__(self, seed_hex):
        self.seed = bytes.fromhex(seed_hex)
        self.counter = 0
        self.words = []

    def next_word(self):
        if not self.words:
            block = hashlib.sha256(self.seed + struct.pack(">I", self.counter)).digest()
            self.counter += 1
            self.words = list(struct.unpack(">8I", block))
        return self.words.pop(0)

    def uniform(self, bound):
        limit = (2 ** 32 // bound) * bound
        while True:
            word = self.next_word()
            if word < limit:
                return word % bound

    def shuffle(self, items):
        items = list(items)
        for index in range(len(items) - 1, 0, -1):
            swap_with = self.uniform(index + 1)
            items[index], items[swap_with] = items[swap_with], items[index]
        return items


# --- draw --------------------------------------------------------------------

def sort_key(value):
    if value is None:
        return None
    if isinstance(value, int):
        return value
    whole, _, frac = value.partition(".")
    sign = -1 if whole.startswith("-") else 1
    return int(whole) * 100 + sign * int((frac + "00")[:2])


def draw(athletes, rule_set, seed_hex):
    stream = Stream(seed_hex)
    field = rule_set["seeding_field"]
    direction = -1 if rule_set["seeding_order"] == "desc" else 1
    policy = rule_set["tie_policy"]
    use_secondary = policy == "fis" and field != "fis_points"

    seeded, unseeded = [], []
    for athlete in athletes:
        key = sort_key(athlete.get("seeding", {}).get(field))
        if key is None:
            unseeded.append(athlete)
        else:
            secondary = sort_key(athlete.get("seeding", {}).get("fis_points")) if use_secondary else None
            seeded.append({"athlete": athlete, "key": key, "secondary": secondary})

    big = 10 ** 18
    seeded.sort(key=lambda entry: (direction * entry["key"], big if entry["secondary"] is None else entry["secondary"], entry["athlete"]["fis_code"].encode()))

    if policy in ("fis", "draw_tie"):
        out, index = [], 0
        while index < len(seeded):
            block_end = index + 1
            while block_end < len(seeded) and seeded[block_end]["key"] == seeded[index]["key"] and seeded[block_end]["secondary"] == seeded[index]["secondary"]:
                block_end += 1
            block = seeded[index:block_end]
            out.extend(stream.shuffle(block) if len(block) > 1 else block)
            index = block_end
        seeded = out

    ranked = [{"athlete": entry["athlete"], "rank": index + 1, "seeded": True, "key": entry["key"]} for index, entry in enumerate(seeded)]
    for athlete in sorted(unseeded, key=lambda athlete: athlete["fis_code"].encode()):
        ranked.append({"athlete": athlete, "rank": len(ranked) + 1, "seeded": False, "key": None})

    seeded_entries = [entry for entry in ranked if entry["seeded"]]
    unseeded_entries = [entry for entry in ranked if not entry["seeded"]]
    seeded_count = len(seeded_entries)
    defs = rule_set["groups"]
    cursor, groups = 0, []
    for group_index, definition in enumerate(defs):
        last = group_index == len(defs) - 1
        end = seeded_count if last or definition["to"] is None else min(definition["to"], seeded_count)
        end = max(end, cursor)
        extended = False
        if not last and 0 < end < seeded_count and end > cursor and seeded_entries[end - 1]["key"] == seeded_entries[end]["key"]:
            if policy in ("fis", "extend_group"):
                while end < seeded_count and seeded_entries[end]["key"] == seeded_entries[end - 1]["key"]:
                    end += 1
                extended = True
            elif policy == "reject":
                raise ValueError("tie at group boundary rejected by rule set")
        members = seeded_entries[cursor:end] + (unseeded_entries if last else [])
        from_rank = cursor + 1
        cursor = end
        if members:
            groups.append({"members": members, "order": definition["order"], "from_rank": from_rank,
                           "to_rank": from_rank + len(members) - 1, "extended": extended})

    results, summaries, order = [], [], 1
    for group_index, group in enumerate(groups):
        group_members = group["members"]
        if group["order"] == "random":
            ordered = stream.shuffle(sorted(group_members, key=lambda member: member["athlete"]["fis_code"].encode()))
        elif group["order"] == "by_seeding":
            ordered = group_members
        else:
            ordered = list(reversed(group_members))
        for pos, member in enumerate(ordered):
            results.append({"fis_code": member["athlete"]["fis_code"], "rank": member["rank"], "seeded": member["seeded"],
                            "group": group_index + 1, "position_in_group": pos + 1, "start_order": order})
            order += 1
        summaries.append({"group": group_index + 1, "from_rank": group["from_rank"], "to_rank": group["to_rank"],
                          "order": group["order"], "size": len(group_members), "extended": group["extended"]})
    return results, summaries


# --- checks ------------------------------------------------------------------

def check_vector(vector):
    errors = []
    athletes = normalize(vector["athletes"])
    rule_set = resolve_rule_set(vector.get("rule_set"), vector.get("groups"))
    expected = vector["expected"]
    slh = sha256_hex(canonical(athletes))
    rule_set_hash = sha256_hex(canonical(rule_set))
    external = vector["external"]
    rnd = dice_randomness(external["dice"]) if external.get("dice") else external["randomness"]
    seed = compute_seed(slh, rule_set_hash, rnd, external["round"])
    results, groups = draw(athletes, rule_set, seed)
    for name, mine, theirs in [
        ("start_list_canonical", canonical(athletes), expected["start_list_canonical"]),
        ("start_list_hash", slh, expected["start_list_hash"]),
        ("rule_set_hash", rule_set_hash, expected["rule_set_hash"]),
        ("external_randomness", rnd, expected["external_randomness"]),
        ("seed", seed, expected["seed"]),
        ("start_order", [result["fis_code"] for result in results], expected["start_order"]),
        ("groups", groups, expected["groups"]),
    ]:
        if mine != theirs:
            errors.append(name)
    return errors


# --- randomness beacons ------------------------------------------------------
# How each beacon's published round proves its own value, by evidence.external.source.
# Mirrors the verify() of each App\Domain\Randomness\RandomnessBeacon. A new beacon adds
# one entry here; a source without one (dice, manual) is checked by other means.

def drand_proof_ok(randomness, proof):
    """drand: the randomness is SHA-256 of the round's BLS signature."""
    return sha256_hex(bytes.fromhex(proof)) == randomness


BEACON_PROOF_CHECKS = {
    "drand": drand_proof_ok,
}


def check_draw(draw_data):
    evidence = draw_data["evidence"]
    errors = []
    start_list = evidence["start_list"]
    if sha256_hex(canonical(start_list)) != evidence["start_list_hash"]:
        errors.append("start_list_hash does not match the published start list")
    if sha256_hex(canonical(draw_data["rule_set"])) != evidence["rule_set_hash"]:
        errors.append("rule_set_hash does not match the published rule set")
    external = evidence["external"]
    proof = external.get("proof", external.get("signature"))  # "signature": draws saved before the rename
    check_proof = BEACON_PROOF_CHECKS.get(external["source"])
    if check_proof and proof and not check_proof(external["randomness"], proof):
        errors.append(f"{external['source']} randomness does not match the round's proof")
    dice = (draw_data.get("details") or {}).get("dice")
    if external["source"] == "dice" and dice and dice_randomness(dice) != external["randomness"]:
        errors.append("dice randomness does not match the dice on record")
    seed = compute_seed(evidence["start_list_hash"], evidence["rule_set_hash"], external["randomness"], external["round"] or 0)
    if seed != evidence["seed"]:
        errors.append("seed does not match its inputs")
    results, _ = draw(start_list, draw_data["rule_set"], seed)
    if [result["fis_code"] for result in results] != [athlete["fis_code"] for athlete in draw_data["athletes"]]:
        errors.append("start order does not match a recomputation")
    return errors


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("file", nargs="?")
    parser.add_argument("--url")
    parser.add_argument("--vectors")
    args = parser.parse_args()

    if args.vectors:
        data = json.load(open(args.vectors, encoding="utf-8"))
        failed = 0
        for vector in data["vectors"]:
            errors = check_vector(vector)
            print(("FAIL " if errors else "ok   ") + vector["name"] + (f"  ({', '.join(errors)})" if errors else ""))
            failed += bool(errors)
        sys.exit(1 if failed else 0)

    if args.url:
        with urllib.request.urlopen(args.url) as response:
            draw_data = json.load(response)
    elif args.file:
        draw_data = json.load(open(args.file, encoding="utf-8"))
    else:
        parser.error("give a draw file, --url or --vectors")

    errors = check_draw(draw_data)
    if draw_data.get("verification") == "reproducible":
        source = draw_data["evidence"]["external"]["source"]
        print(f"Note: one-shot draw. The randomness is the first {source} round published after the request, so nobody knew it in advance.")
    elif draw_data.get("verification") == "witnessed_dice":
        fallback = (draw_data.get("details") or {}).get("randomness_fallback") or {}
        print(f"Note: the randomness beacon was unreachable; witnessed dice ({', '.join(fallback.get('witnesses', []))}) were used instead.")
    if errors:
        print("NOT VERIFIED:\n  - " + "\n  - ".join(errors))
        sys.exit(1)
    print(f"VERIFIED: draw {draw_data['id']}, seed {e_seed(draw_data)}, {len(draw_data['athletes'])} athletes, order recomputed exactly.")


def e_seed(draw_data):
    return draw_data["evidence"]["seed"][:16] + "..."


if __name__ == "__main__":
    main()
