#!/usr/bin/env python3
"""Independent verifier for FIS draws (algorithm fisher-yates-sha256-v1).

Standard library only, so a team can run it without installing anything.

    python3 verify.py draw.json            # a draw as returned by GET /draws/{id}
    python3 verify.py --url https://.../draws/01J...
    python3 verify.py --vectors spec/test-vectors.json

It recomputes the start-list hash, rule-set hash, commitment, seed and the full
start order from the published evidence, and reports every mismatch.
"""
import argparse
import hashlib
import json
import struct
import sys
import urllib.request

DOMAIN = b"FIS-DRAW-v1"
# Mirrors App\Enums\SeedingType. Types found under "seeding" are kept even when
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
        return "[" + ",".join(canonical(v) for v in value) + "]"
    if isinstance(value, dict):
        keys = sorted(value.keys(), key=lambda k: k.encode("utf-16-be"))
        return "{" + ",".join(json.dumps(k, ensure_ascii=False) + ":" + canonical(value[k]) for k in keys) + "}"
    raise TypeError(type(value))


def sha256_hex(data):
    return hashlib.sha256(data if isinstance(data, bytes) else data.encode()).hexdigest()


# --- start list and rule set -------------------------------------------------

def points(v):
    # Two decimals, half away from zero, as PHP round() + number_format().
    from decimal import Decimal, ROUND_HALF_UP
    return str(Decimal(str(v)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP))


def normalize(athletes):
    out = []
    for a in athletes:
        nested = a.get("seeding") or {}
        seeding = {}
        for f in sorted(set(SEEDING_FIELDS) | set(nested)):
            v = a.get(f, nested.get(f))
            if v is not None:
                seeding[f] = int(v) if f in INTEGER_FIELDS else points(v)
        athlete = {
            "fis_code": str(a["fis_code"]),
            "name": str(a["name"]).strip(),
            "nation": str(a["nation"]).upper(),
            "birth_year": int(a["birth_year"]),
        }
        if seeding:
            athlete["seeding"] = seeding
        out.append(athlete)
    return sorted(out, key=lambda x: x["fis_code"].encode())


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
    for i, g in enumerate(groups):
        frm = int(g.get("from", expected))
        to = g.get("to")
        to = None if to is None else int(to)
        if frm != expected:
            raise ValueError("groups must be contiguous")
        resolved.append({"from": frm, "to": to, "order": g.get("order", "random")})
        expected = None if to is None else to + 1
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

def compute_seed(start_list_hash, rule_set_hash, server_secret, external_randomness, external_round):
    data = (DOMAIN + bytes.fromhex(start_list_hash) + bytes.fromhex(rule_set_hash)
            + bytes.fromhex(server_secret) + bytes.fromhex(external_randomness)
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

    def uniform(self, n):
        limit = (2 ** 32 // n) * n
        while True:
            w = self.next_word()
            if w < limit:
                return w % n

    def shuffle(self, items):
        items = list(items)
        for i in range(len(items) - 1, 0, -1):
            j = self.uniform(i + 1)
            items[i], items[j] = items[j], items[i]
        return items


# --- draw --------------------------------------------------------------------

def sort_key(v):
    if v is None:
        return None
    if isinstance(v, int):
        return v
    whole, _, frac = v.partition(".")
    sign = -1 if whole.startswith("-") else 1
    return int(whole) * 100 + sign * int((frac + "00")[:2])


def draw(athletes, rule_set, seed_hex):
    stream = Stream(seed_hex)
    field = rule_set["seeding_field"]
    direction = -1 if rule_set["seeding_order"] == "desc" else 1
    policy = rule_set["tie_policy"]
    use_secondary = policy == "fis" and field != "fis_points"

    seeded, unseeded = [], []
    for a in athletes:
        key = sort_key(a.get("seeding", {}).get(field))
        if key is None:
            unseeded.append(a)
        else:
            sec = sort_key(a.get("seeding", {}).get("fis_points")) if use_secondary else None
            seeded.append({"athlete": a, "key": key, "secondary": sec})

    big = 10 ** 18
    seeded.sort(key=lambda s: (direction * s["key"], big if s["secondary"] is None else s["secondary"], s["athlete"]["fis_code"].encode()))

    if policy in ("fis", "draw_tie"):
        out, i = [], 0
        while i < len(seeded):
            j = i + 1
            while j < len(seeded) and seeded[j]["key"] == seeded[i]["key"] and seeded[j]["secondary"] == seeded[i]["secondary"]:
                j += 1
            block = seeded[i:j]
            out.extend(stream.shuffle(block) if len(block) > 1 else block)
            i = j
        seeded = out

    ranked = [{"athlete": s["athlete"], "rank": i + 1, "seeded": True, "key": s["key"]} for i, s in enumerate(seeded)]
    for a in sorted(unseeded, key=lambda a: a["fis_code"].encode()):
        ranked.append({"athlete": a, "rank": len(ranked) + 1, "seeded": False, "key": None})

    s_list = [r for r in ranked if r["seeded"]]
    u_list = [r for r in ranked if not r["seeded"]]
    n = len(s_list)
    defs = rule_set["groups"]
    cursor, groups = 0, []
    for gi, d in enumerate(defs):
        last = gi == len(defs) - 1
        end = n if last or d["to"] is None else min(d["to"], n)
        end = max(end, cursor)
        extended = False
        if not last and 0 < end < n and end > cursor and s_list[end - 1]["key"] == s_list[end]["key"]:
            if policy in ("fis", "extend_group"):
                while end < n and s_list[end]["key"] == s_list[end - 1]["key"]:
                    end += 1
                extended = True
            elif policy == "reject":
                raise ValueError("tie at group boundary rejected by rule set")
        members = s_list[cursor:end] + (u_list if last else [])
        from_rank = cursor + 1
        cursor = end
        if members:
            groups.append({"members": members, "order": d["order"], "from_rank": from_rank,
                           "to_rank": from_rank + len(members) - 1, "extended": extended})

    results, summaries, order = [], [], 1
    for gi, g in enumerate(groups):
        m = g["members"]
        if g["order"] == "random":
            ordered = stream.shuffle(sorted(m, key=lambda x: x["athlete"]["fis_code"].encode()))
        elif g["order"] == "by_seeding":
            ordered = m
        else:
            ordered = list(reversed(m))
        for pos, x in enumerate(ordered):
            results.append({"fis_code": x["athlete"]["fis_code"], "rank": x["rank"], "seeded": x["seeded"],
                            "group": gi + 1, "position_in_group": pos + 1, "start_order": order})
            order += 1
        summaries.append({"group": gi + 1, "from_rank": g["from_rank"], "to_rank": g["to_rank"],
                          "order": g["order"], "size": len(m), "extended": g["extended"]})
    return results, summaries


# --- checks ------------------------------------------------------------------

def check_vector(v):
    errors = []
    athletes = normalize(v["athletes"])
    rs = resolve_rule_set(v.get("rule_set"), v.get("groups"))
    exp = v["expected"]
    slh = sha256_hex(canonical(athletes))
    rsh = sha256_hex(canonical(rs))
    ext = v["external"]
    rnd = dice_randomness(ext["dice"]) if ext.get("dice") else ext["randomness"]
    seed = compute_seed(slh, rsh, v["server_secret"], rnd, ext["round"])
    results, groups = draw(athletes, rs, seed)
    for name, mine, theirs in [
        ("start_list_canonical", canonical(athletes), exp["start_list_canonical"]),
        ("start_list_hash", slh, exp["start_list_hash"]),
        ("rule_set_hash", rsh, exp["rule_set_hash"]),
        ("commitment", sha256_hex(bytes.fromhex(v["server_secret"])), exp["commitment"]),
        ("seed", seed, exp["seed"]),
        ("start_order", [r["fis_code"] for r in results], exp["start_order"]),
        ("groups", groups, exp["groups"]),
    ]:
        if mine != theirs:
            errors.append(name)
    return errors


def check_draw(d):
    e = d["evidence"]
    errors = []
    start_list = e["start_list"]
    if sha256_hex(canonical(start_list)) != e["start_list_hash"]:
        errors.append("start_list_hash does not match the published start list")
    if sha256_hex(canonical(d["rule_set"])) != e["rule_set_hash"]:
        errors.append("rule_set_hash does not match the published rule set")
    if e.get("commitment") and sha256_hex(bytes.fromhex(e["server_secret"])) != e["commitment"]:
        errors.append("server_secret does not match the commitment")
    ext = e["external"]
    if ext["source"] == "drand" and ext.get("signature"):
        if sha256_hex(bytes.fromhex(ext["signature"])) != ext["randomness"]:
            errors.append("drand randomness is not SHA-256(signature)")
    dice = (d.get("details") or {}).get("dice")
    if ext["source"] == "dice" and dice and dice_randomness(dice) != ext["randomness"]:
        errors.append("dice randomness does not match the dice on record")
    seed = compute_seed(e["start_list_hash"], e["rule_set_hash"], e["server_secret"], ext["randomness"], ext["round"] or 0)
    if seed != e["seed"]:
        errors.append("seed does not match its inputs")
    results, _ = draw(start_list, d["rule_set"], seed)
    if [r["fis_code"] for r in results] != [a["fis_code"] for a in d["athletes"]]:
        errors.append("start order does not match a recomputation")
    return errors


def main():
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("file", nargs="?")
    p.add_argument("--url")
    p.add_argument("--vectors")
    args = p.parse_args()

    if args.vectors:
        data = json.load(open(args.vectors, encoding="utf-8"))
        failed = 0
        for v in data["vectors"]:
            errs = check_vector(v)
            print(("FAIL " if errs else "ok   ") + v["name"] + (f"  ({', '.join(errs)})" if errs else ""))
            failed += bool(errs)
        sys.exit(1 if failed else 0)

    if args.url:
        with urllib.request.urlopen(args.url) as r:
            d = json.load(r)
    elif args.file:
        d = json.load(open(args.file, encoding="utf-8"))
    else:
        p.error("give a draw file, --url or --vectors")

    errs = check_draw(d)
    if d.get("verification") == "reproducible":
        print("Note: one-shot draw. It is reproducible, but no commitment was published before it.")
    elif d.get("verification") == "witnessed_dice":
        fb = (d.get("details") or {}).get("randomness_fallback") or {}
        print(f"Note: the randomness beacon was unreachable; witnessed dice ({', '.join(fb.get('witnesses', []))}) were used instead.")
    if errs:
        print("NOT VERIFIED:\n  - " + "\n  - ".join(errs))
        sys.exit(1)
    print(f"VERIFIED: draw {d['id']}, seed {e_seed(d)}, {len(d['athletes'])} athletes, order recomputed exactly.")


def e_seed(d):
    return d["evidence"]["seed"][:16] + "..."


if __name__ == "__main__":
    main()
