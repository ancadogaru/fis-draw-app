<?php

namespace App\Domain\Draw;

/**
 * Turns a canonical start list, a resolved rule set and a seed into a start order.
 * Pure and deterministic: same inputs, same order, in PHP, TypeScript and Python.
 * The steps and the order in which they consume the random stream are specified
 * in docs/ALGORITHM.md and must not change without a new algorithm version.
 *
 * @phpstan-type Seeded array{athlete: array<string, mixed>, key: int, secondary: int|null}
 * @phpstan-type Ranked array{athlete: array<string, mixed>, rank: int, seeded: bool, key: int|null}
 * @phpstan-type Group array{members: list<Ranked>, order: string, from_rank: int, to_rank: int, extended: bool}
 */
final class DrawEngine
{
    public const ALGORITHM = 'fisher-yates-sha256-v1';

    /**
     * @param  list<array<string, mixed>>  $athletes  canonical, from StartList::normalize()
     * @param  array<string, mixed>  $ruleSet  from RuleSet::resolve()
     * @return array{results: list<array<string, mixed>>, groups: list<array<string, mixed>>}
     *
     * @throws DrawInputException when the rule set is missing a field or has an unknown value
     */
    public function draw(array $athletes, array $ruleSet, string $seedHex): array
    {
        RuleSet::check($ruleSet); // a rule set from a file or the database: refused clearly, never a crash mid-draw
        $stream = RandomStream::fromHex($seedHex);
        $ranked = $this->rank($athletes, $ruleSet, $stream);
        $groups = $this->assignGroups($ranked, $ruleSet);

        $results = [];
        $startOrder = 1;
        $groupSummaries = [];
        foreach ($groups as $gi => $group) {
            $members = $group['members'];
            $ordered = match (GroupOrder::from($group['order'])) {
                GroupOrder::Random => $stream->shuffle($this->byFisCode($members)),
                GroupOrder::BySeeding => $members,
                GroupOrder::ReverseSeeding => array_reverse($members),
            };
            foreach ($ordered as $pos => $m) {
                $results[] = [
                    'fis_code' => $m['athlete']['fis_code'],
                    'rank' => $m['rank'],
                    'seeded' => $m['seeded'],
                    'group' => $gi + 1,
                    'position_in_group' => $pos + 1,
                    'start_order' => $startOrder++,
                ];
            }
            $groupSummaries[] = [
                'group' => $gi + 1,
                'from_rank' => $group['from_rank'],
                'to_rank' => $group['to_rank'],
                'order' => $group['order'],
                'size' => count($members),
                'extended' => $group['extended'],
            ];
        }

        return ['results' => $results, 'groups' => $groupSummaries];
    }

    /**
     * Step 1: ranking. Seeded athletes sorted by the seeding field (then FIS points
     * under the "fis" tie policy), ties broken by FIS code; under "fis" and
     * "draw_tie", each block of exactly tied athletes is then shuffled with the stream.
     * Unseeded athletes follow, by FIS code.
     *
     * @param  list<array<string, mixed>>  $athletes
     * @param  array<string, mixed>  $ruleSet
     * @return list<Ranked>
     */
    private function rank(array $athletes, array $ruleSet, RandomStream $stream): array
    {
        $field = $ruleSet['seeding_field'];
        $dir = SortOrder::from($ruleSet['seeding_order']) === SortOrder::Desc ? -1 : 1;
        $policy = TiePolicy::from($ruleSet['tie_policy']);
        $useSecondary = $policy === TiePolicy::Fis && $field !== SeedingType::FisPoints->value;

        $seeded = [];
        $unseeded = [];
        foreach ($athletes as $a) {
            $key = StartList::sortKey(StartList::value($a, $field));
            if ($key === null) {
                $unseeded[] = $a;
            } else {
                $secondary = $useSecondary ? StartList::sortKey(StartList::value($a, SeedingType::FisPoints->value)) : null;
                $seeded[] = ['athlete' => $a, 'key' => $key, 'secondary' => $secondary];
            }
        }

        usort($seeded, function ($x, $y) use ($dir) {
            return ($dir * ($x['key'] <=> $y['key']))
                ?: $this->compareSecondary($x['secondary'], $y['secondary'])
                ?: strcmp($x['athlete']['fis_code'], $y['athlete']['fis_code']);
        });

        if ($policy->shufflesTies()) {
            $seeded = $this->shuffleTieBlocks($seeded, $stream);
        }

        $ranked = [];
        foreach ($seeded as $i => $s) {
            $ranked[] = ['athlete' => $s['athlete'], 'rank' => $i + 1, 'seeded' => true, 'key' => $s['key']];
        }
        foreach ($this->byFisCodeRaw($unseeded) as $a) {
            $ranked[] = ['athlete' => $a, 'rank' => count($ranked) + 1, 'seeded' => false, 'key' => null];
        }

        return $ranked;
    }

    /** Missing FIS points rank after any present value. */
    private function compareSecondary(?int $a, ?int $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if ($a === null) {
            return 1;
        }
        if ($b === null) {
            return -1;
        }

        return $a <=> $b;
    }

    /**
     * @param  list<Seeded>  $seeded
     * @return list<Seeded>
     */
    private function shuffleTieBlocks(array $seeded, RandomStream $stream): array
    {
        $out = [];
        $n = count($seeded);
        $i = 0;
        while ($i < $n) {
            $j = $i + 1;
            while ($j < $n && $seeded[$j]['key'] === $seeded[$i]['key'] && $seeded[$j]['secondary'] === $seeded[$i]['secondary']) {
                $j++;
            }
            $block = array_slice($seeded, $i, $j - $i);
            foreach (count($block) > 1 ? $stream->shuffle($block) : $block as $b) {
                $out[] = $b;
            }
            $i = $j;
        }

        return $out;
    }

    /**
     * Step 2: groups. A group takes seeded athletes up to its "to" rank. When the
     * athlete at the boundary ties (same seeding value) with the next one,
     * "fis" and "extend_group" extend the group to every tied athlete, "draw_tie"
     * cuts the (already shuffled) tie block, "reject" refuses the draw. Later
     * groups start after the previous group ends. Unseeded athletes all join the last group.
     *
     * @param  list<Ranked>  $ranked
     * @param  array<string, mixed>  $ruleSet
     * @return list<Group>
     */
    private function assignGroups(array $ranked, array $ruleSet): array
    {
        $seeded = array_values(array_filter($ranked, fn ($r) => $r['seeded']));
        $unseeded = array_values(array_filter($ranked, fn ($r) => ! $r['seeded']));
        $seededCount = count($seeded);
        $defs = $ruleSet['groups'];
        $cursor = 0;
        $groups = [];

        foreach ($defs as $gi => $def) {
            $isLast = $gi === count($defs) - 1;
            $end = $isLast || $def['to'] === null ? $seededCount : min($def['to'], $seededCount);
            $end = max($end, $cursor);
            $extended = false;

            if (! $isLast && $end > 0 && $end < $seededCount && $end > $cursor
                && $seeded[$end - 1]['key'] === $seeded[$end]['key']) {
                switch (TiePolicy::from($ruleSet['tie_policy'])) {
                    case TiePolicy::Fis:
                    case TiePolicy::ExtendGroup:
                        while ($end < $seededCount && $seeded[$end]['key'] === $seeded[$end - 1]['key']) {
                            $end++;
                        }
                        $extended = true;
                        break;
                    case TiePolicy::Reject:
                        throw new DrawInputException(
                            'Athletes tie on the boundary of group '.($gi + 1).' at rank '.$end.'; the rule set says to reject.',
                            ['rule_set.tie_policy' => ['Tie at group boundary.']]
                        );
                }
            }

            $members = array_slice($seeded, $cursor, $end - $cursor);
            if ($isLast) {
                $members = array_merge($members, $unseeded);
            }
            $fromRank = $cursor + 1;
            $cursor = $end;

            if ($members === []) {
                continue;
            }
            $groups[] = [
                'members' => $members,
                'order' => $def['order'],
                'from_rank' => $fromRank,
                'to_rank' => $fromRank + count($members) - 1,
                'extended' => $extended,
            ];
        }

        return $groups;
    }

    /**
     * @param  list<Ranked>  $members
     * @return list<Ranked>
     */
    private function byFisCode(array $members): array
    {
        usort($members, fn ($x, $y) => strcmp($x['athlete']['fis_code'], $y['athlete']['fis_code']));

        return $members;
    }

    /**
     * @param  list<array<string, mixed>>  $athletes
     * @return list<array<string, mixed>>
     */
    private function byFisCodeRaw(array $athletes): array
    {
        usort($athletes, fn ($x, $y) => strcmp($x['fis_code'], $y['fis_code']));

        return $athletes;
    }
}
