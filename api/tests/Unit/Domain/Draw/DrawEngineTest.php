<?php

namespace Tests\Unit\Domain\Draw;

use App\Console\Commands\GenerateTestVectors;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\StartList;
use App\Domain\Draw\TiePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawEngine::class)]
class DrawEngineTest extends TestCase
{
    private const SEED = 'a3f1c2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /** @return array<string, array{array<string, mixed>}> */
    public static function vectors(): array
    {
        $file = json_decode(file_get_contents(__DIR__.'/../../../../../spec/test-vectors.json'), true);

        return array_combine(array_column($file['vectors'], 'name'), array_map(fn ($vector) => [$vector], $file['vectors']));
    }

    /** @param  array<string, mixed>  $vector */
    #[DataProvider('vectors')]
    public function test_published_test_vectors(array $vector): void
    {
        $actual = GenerateTestVectors::compute(new DrawEngine, $vector);
        $this->assertSame($vector['expected'], $actual['expected']);
    }

    public function test_same_seed_gives_same_order_and_input_order_does_not_matter(): void
    {
        $athletes = $this->athletes(25);
        $rules = RuleSet::resolve(null, null);
        $drawn = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, self::SEED);
        $drawnReversed = (new DrawEngine)->draw(StartList::normalize(array_reverse($athletes)), $rules, self::SEED);
        $this->assertSame($drawn, $drawnReversed);

        $drawnOtherSeed = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, str_repeat('1', 64));
        $this->assertNotSame(array_column($drawn['results'], 'fis_code'), array_column($drawnOtherSeed['results'], 'fis_code'));
    }

    public function test_group_boundaries_are_respected(): void
    {
        $result = (new DrawEngine)->draw(StartList::normalize($this->athletes(25)), RuleSet::resolve(null, null), self::SEED);
        foreach ($result['results'] as $row) {
            $expectedGroup = $row['rank'] <= 7 ? 1 : ($row['rank'] <= 15 ? 2 : 3);
            $this->assertSame($expectedGroup, $row['group'], "rank {$row['rank']}");
        }
        $this->assertSame(range(1, 25), array_column($result['results'], 'start_order'));
        // Group 1 starts first: start orders 1-7 hold exactly ranks 1-7.
        $first = array_slice($result['results'], 0, 7);
        $this->assertEqualsCanonicalizing(range(1, 7), array_column($first, 'rank'));
    }

    public function test_fis_tie_policy_extends_the_group_to_all_tied_athletes(): void
    {
        $athletes = $this->athletes(12);
        $athletes[6]['fis_points'] = $athletes[7]['fis_points'] = $athletes[8]['fis_points'] = 21; // ranks 7, 8, 9 tie
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(null, null), self::SEED);
        $this->assertSame(9, $result['groups'][0]['size']);
        $this->assertTrue($result['groups'][0]['extended']);
        $this->assertSame(10, $result['groups'][1]['from_rank']);
    }

    public function test_reject_tie_policy_refuses_a_boundary_tie(): void
    {
        $athletes = $this->athletes(12);
        $athletes[6]['fis_points'] = $athletes[7]['fis_points'] = 21;
        $this->expectException(DrawInputException::class);
        (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(['tie_policy' => 'reject'], null), self::SEED);
    }

    public function test_unseeded_athletes_always_go_to_the_last_group(): void
    {
        $athletes = $this->athletes(10);
        $athletes[0]['fis_points'] = null; // would be the best ranked
        $athletes[1]['fis_points'] = null;
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(null, null), self::SEED);
        $byCode = array_column($result['results'], null, 'fis_code');
        $this->assertSame(3, $byCode['6540001']['group']); // 8 seeded fill groups 1 and 2; unseeded go to the last group
        $this->assertFalse($byCode['6540001']['seeded']);
    }

    public function test_by_seeding_order_keeps_ranking(): void
    {
        $rules = RuleSet::resolve(null, [['from' => 1, 'to' => 3], ['from' => 4, 'to' => null, 'order' => 'by_seeding']]);
        $result = (new DrawEngine)->draw(StartList::normalize($this->athletes(8)), $rules, self::SEED);
        $this->assertSame([4, 5, 6, 7, 8], array_column(array_slice($result['results'], 3), 'rank'));
    }

    public function test_desc_order_ranks_higher_values_first(): void
    {
        $athletes = $this->athletes(5);
        foreach ($athletes as $index => $athlete) {
            $athletes[$index]['wcsl_points'] = 100 * ($index + 1); // the last athlete has the most points
        }
        $rules = RuleSet::resolve(['seeding_field' => 'wcsl_points'], [['from' => 1, 'to' => null, 'order' => 'by_seeding']]);
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, self::SEED);
        $this->assertSame('6540005', $result['results'][0]['fis_code']);
    }

    public function test_reverse_seeding_starts_with_the_lowest_ranked(): void
    {
        $rules = RuleSet::resolve(null, [['from' => 1, 'to' => 5, 'order' => 'reverse_seeding'], ['from' => 6, 'to' => null, 'order' => 'by_seeding']]);
        $result = (new DrawEngine)->draw(StartList::normalize($this->athletes(8)), $rules, self::SEED);
        $this->assertSame([5, 4, 3, 2, 1, 6, 7, 8], array_column($result['results'], 'rank'));
    }

    // --- uniformity through the whole engine -------------------------------

    /** Draws through the engine (ranking, groups, shuffle) for the uniformity test. */
    private const ENGINE_UNIFORMITY_DRAWS = 14_000;

    /** Pearson chi-square 0.999 quantiles, by degrees of freedom. */
    private const CHI_SQUARE_999 = [
        1 => 10.83,
        16 => 39.25,
        36 => 67.99,
        49 => 85.35,
        59 => 98.32,
    ];

    /**
     * RandomStreamTest proves the shuffle is uniform; this proves the engine keeps it so:
     * 20 seeded athletes, the default groups 1-7, 8-15, 16-20, many seeds. In each group,
     * each athlete takes each position equally often, and nobody ever leaves their group.
     */
    public function test_positions_within_each_group_are_uniform_through_the_engine(): void
    {
        $athletes = StartList::normalize($this->athletes(20));
        $rules = RuleSet::resolve(null, null);
        $groups = [
            1 => range(1, 7),
            2 => range(8, 15),
            3 => range(16, 20),
        ];
        $counts = [];

        for ($index = 0; $index < self::ENGINE_UNIFORMITY_DRAWS; $index++) {
            $result = (new DrawEngine)->draw($athletes, $rules, hash('sha256', "engine-uniformity-$index"));
            foreach ($result['results'] as $row) {
                $this->assertContains($row['rank'], $groups[$row['group']], 'an athlete left their draw group');
                $counts[$row['group']][$row['rank']][$row['position_in_group']] = ($counts[$row['group']][$row['rank']][$row['position_in_group']] ?? 0) + 1;
            }
        }

        foreach (array_keys($groups) as $group) {
            $size = count($groups[$group]);
            $expected = self::ENGINE_UNIFORMITY_DRAWS / $size;
            $chi2 = 0.0;
            foreach ($groups[$group] as $rank) {
                foreach (range(1, $size) as $position) {
                    $chi2 += (($counts[$group][$rank][$position] ?? 0) - $expected) ** 2 / $expected;
                }
            }
            $degreesOfFreedom = ($size - 1) ** 2;
            $this->assertLessThan(self::CHI_SQUARE_999[$degreesOfFreedom], $chi2, "group $group: chi-square $chi2 with $degreesOfFreedom degrees of freedom");
        }
    }

    // --- ties -------------------------------------------------------------

    /**
     * Ranks 7, 8 and 9 tie on 21 FIS points; groups 1-7, 8-15, rest.
     *
     * @return list<array<string, mixed>>
     */
    private function boundaryTie(int $size = 12): array
    {
        $athletes = $this->athletes($size);
        $athletes[6]['fis_points'] = $athletes[7]['fis_points'] = $athletes[8]['fis_points'] = 21;

        return $athletes;
    }

    /** @return list<string> */
    private function seeds(int $count): array
    {
        return array_map(fn ($index) => hash('sha256', "tie-seed-$index"), range(1, $count));
    }

    /**
     * fis_code => rank
     *
     * @param  array{results: list<array<string, mixed>>, groups: list<array<string, mixed>>}  $result
     * @return array<array-key, int>
     */
    private function ranks(array $result): array
    {
        $ranks = array_column($result['results'], 'rank', 'fis_code');
        ksort($ranks);

        return $ranks;
    }

    public function test_extend_group_extends_and_orders_ties_by_fis_code_without_randomness(): void
    {
        $rules = RuleSet::resolve(['tie_policy' => 'extend_group'], null);
        $ranks = [];
        foreach ($this->seeds(10) as $seed) {
            $result = (new DrawEngine)->draw(StartList::normalize($this->boundaryTie()), $rules, $seed);
            $this->assertSame(9, $result['groups'][0]['size']);
            $this->assertTrue($result['groups'][0]['extended']);
            $ranks[] = $this->ranks($result);
        }
        $this->assertCount(1, array_unique(array_map('serialize', $ranks)), 'the ranking does not depend on the seed');
        $this->assertSame([7, 8, 9], [$ranks[0]['6540007'], $ranks[0]['6540008'], $ranks[0]['6540009']]);
    }

    public function test_fis_policy_extends_the_group_and_the_draw_orders_the_tied_athletes(): void
    {
        $rules = RuleSet::resolve(['tie_policy' => 'fis'], null);
        $seenAtRank7 = [];
        foreach ($this->seeds(40) as $seed) {
            $result = (new DrawEngine)->draw(StartList::normalize($this->boundaryTie()), $rules, $seed);
            $this->assertSame(9, $result['groups'][0]['size']);
            $this->assertSame(10, $result['groups'][1]['from_rank']);
            $ranks = $this->ranks($result);
            $this->assertEqualsCanonicalizing([7, 8, 9], [$ranks['6540007'], $ranks['6540008'], $ranks['6540009']]);
            $seenAtRank7[array_search(7, $ranks, true)] = true;
        }
        $this->assertCount(3, $seenAtRank7, 'each tied athlete can get the better rank');
    }

    public function test_fis_policy_breaks_a_tie_on_another_list_by_fis_points_first(): void
    {
        $athletes = $this->athletes(10);
        foreach ($athletes as $index => $athlete) {
            $athletes[$index]['wcsl_points'] = 1000 - 10 * $index;
        }
        $athletes[6]['wcsl_points'] = $athletes[7]['wcsl_points'] = 935; // tie on WCSL at ranks 7 and 8
        $athletes[6]['fis_points'] = 30;
        $athletes[7]['fis_points'] = 5; // better FIS points
        $rules = RuleSet::resolve(['seeding_field' => 'wcsl_points', 'tie_policy' => 'fis'], null);

        foreach ($this->seeds(10) as $seed) {
            $result = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, $seed);
            $ranks = $this->ranks($result);
            $this->assertSame(7, $ranks['6540008'], 'better FIS points rank first, no draw needed');
            $this->assertSame(8, $ranks['6540007']);
            $this->assertSame(8, $result['groups'][0]['size'], 'the group is still extended to both');
        }
    }

    public function test_draw_tie_keeps_the_group_size_and_the_draw_decides_who_goes_up(): void
    {
        $rules = RuleSet::resolve(['tie_policy' => 'draw_tie'], null);
        $inGroup1 = [];
        foreach ($this->seeds(40) as $seed) {
            $result = (new DrawEngine)->draw(StartList::normalize($this->boundaryTie()), $rules, $seed);
            $this->assertSame(7, $result['groups'][0]['size']);
            $this->assertFalse($result['groups'][0]['extended']);
            $group1 = array_column(array_filter($result['results'], fn ($row) => $row['group'] === 1), 'fis_code');
            $tiedInGroup1 = array_values(array_intersect(['6540007', '6540008', '6540009'], $group1));
            $this->assertCount(1, $tiedInGroup1, 'exactly one of the three tied athletes stays in group 1');
            $inGroup1[$tiedInGroup1[0]] = true;
        }
        $this->assertCount(3, $inGroup1, 'each tied athlete can be the one that goes up');
    }

    public function test_a_tie_inside_a_group_changes_no_group_under_any_policy(): void
    {
        $athletes = $this->athletes(12);
        $athletes[2]['fis_points'] = $athletes[3]['fis_points'] = 10; // ranks 3 and 4
        foreach (TiePolicy::values() as $policy) {
            $result = (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(['tie_policy' => $policy], null), self::SEED);
            $this->assertSame([7, 5], [$result['groups'][0]['size'], $result['groups'][1]['size']], $policy);
            $this->assertFalse($result['groups'][0]['extended'], $policy);
        }
    }

    public function test_a_tie_on_the_second_boundary_extends_group_two_only(): void
    {
        $athletes = $this->athletes(20);
        $athletes[14]['fis_points'] = $athletes[15]['fis_points'] = 46; // ranks 15 and 16
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(null, null), self::SEED);

        $this->assertSame(7, $result['groups'][0]['size']);
        $this->assertSame(9, $result['groups'][1]['size']);
        $this->assertTrue($result['groups'][1]['extended']);
        $this->assertSame(17, $result['groups'][2]['from_rank']);
    }

    public function test_an_extension_can_swallow_the_next_group(): void
    {
        $athletes = $this->athletes(10);
        foreach ([2, 3, 4, 5] as $index) {
            $athletes[$index]['fis_points'] = 12; // ranks 3 to 6 tie
        }
        $rules = RuleSet::resolve(null, [['from' => 1, 'to' => 3], ['from' => 4, 'to' => 5], ['from' => 6, 'to' => null]]);
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, self::SEED);

        $this->assertSame(6, $result['groups'][0]['size'], 'group 1 takes every tied athlete');
        $this->assertCount(2, $result['groups'], 'group 2 (ranks 4-5) is empty and dropped');
        $this->assertSame(7, $result['groups'][1]['from_rank']);
        $this->assertSame(range(1, 10), array_column($result['results'], 'start_order'));
    }

    public function test_reject_also_refuses_a_tie_on_a_later_boundary(): void
    {
        $athletes = $this->athletes(20);
        $athletes[14]['fis_points'] = $athletes[15]['fis_points'] = 46;
        $this->expectException(DrawInputException::class);
        $this->expectExceptionMessage('boundary of group 2 at rank 15');
        (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(['tie_policy' => 'reject'], null), self::SEED);
    }

    public function test_unseeded_athletes_never_count_as_a_tie(): void
    {
        $athletes = $this->athletes(9);
        $athletes[7]['fis_points'] = $athletes[8]['fis_points'] = null; // two without points right after rank 7
        $result = (new DrawEngine)->draw(StartList::normalize($athletes), RuleSet::resolve(['tie_policy' => 'reject'], null), self::SEED);

        $this->assertSame(7, $result['groups'][0]['size']);
        $this->assertFalse($result['groups'][0]['extended']);
    }

    /** @return array<string, array{callable(array<string, mixed>): array<string, mixed>, string}> */
    public static function brokenRuleSets(): array
    {
        return [
            'tie policy missing' => [function (array $ruleSet) {
                unset($ruleSet['tie_policy']);

                return $ruleSet;
            }, 'The rule set is incomplete or not in its resolved form.'],
            'seeding order missing' => [function (array $ruleSet) {
                unset($ruleSet['seeding_order']);

                return $ruleSet;
            }, 'The rule set is incomplete or not in its resolved form.'],
            'seeding field missing' => [function (array $ruleSet) {
                unset($ruleSet['seeding_field']);

                return $ruleSet;
            }, 'The rule set is incomplete or not in its resolved form.'],
            'tie policy unknown' => [fn (array $ruleSet) => ['tie_policy' => 'coin_flip'] + $ruleSet, 'Unknown tie policy coin_flip.'],
            'seeding order unknown' => [fn (array $ruleSet) => ['seeding_order' => 'sideways'] + $ruleSet, 'Unknown seeding order sideways.'],
            'seeding field unknown' => [fn (array $ruleSet) => ['seeding_field' => 'shoe_size'] + $ruleSet, 'Unknown seeding field shoe_size.'],
            'group order unknown' => [function (array $ruleSet) {
                $ruleSet['groups'][0]['order'] = 'alphabetical';

                return $ruleSet;
            }, 'Unknown order alphabetical.'],
            'empty' => [fn (array $ruleSet) => [], 'The rule set is incomplete or not in its resolved form.'],
        ];
    }

    /** A rule set that did not come from RuleSet::resolve() (a file, the database) is refused before anything is drawn, never a crash. */
    #[DataProvider('brokenRuleSets')]
    public function test_a_broken_rule_set_is_refused_before_drawing(callable $break, string $message): void
    {
        $this->expectExceptionObject(new DrawInputException($message));
        (new DrawEngine)->draw(StartList::normalize($this->athletes(10)), $break(RuleSet::resolve(null, null)), self::SEED);
    }

    // --- properties over random start lists --------------------------------

    /** Random start lists checked by the property test; PHP's RNG is seeded, so every run checks the same ones. */
    private const PROPERTY_CASES = 300;

    /** Sizes that sit on or next to the default group boundaries, besides random ones. */
    private const EDGE_SIZES = [1, 2, 7, 8, 15, 16, 100];

    /**
     * Whatever the start list (size, seeding, ties, unseeded athletes) and the groups:
     * every athlete starts exactly once, start orders run 1..n, every group starts after
     * the one before it, ranks follow the FIS points, and the order depends on the seed
     * only, never on the order the athletes were sent in.
     */
    public function test_invariants_hold_for_random_start_lists_and_groups(): void
    {
        mt_srand(20261215);
        $refusedBoundaryTies = 0;

        for ($case = 0; $case < self::PROPERTY_CASES; $case++) {
            $size = self::EDGE_SIZES[$case] ?? mt_rand(1, 120);
            $athletes = $this->randomAthletes($size);
            $policies = TiePolicy::cases();
            $rules = RuleSet::resolve(['tie_policy' => $policies[mt_rand(0, count($policies) - 1)]->value], $this->randomGroups($size));
            $seed = hash('sha256', "property-$case");

            try {
                $drawn = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, $seed);
            } catch (DrawInputException) {
                $this->assertSame(TiePolicy::Reject->value, $rules['tie_policy'], "case $case: only the reject policy may refuse a start list");
                $refusedBoundaryTies++;

                continue;
            }
            $results = $drawn['results'];

            $this->assertEqualsCanonicalizing(array_column($athletes, 'fis_code'), array_column($results, 'fis_code'), "case $case: every athlete exactly once");
            $this->assertSame(range(1, $size), array_column($results, 'start_order'), "case $case: start orders 1..n without gaps");
            $this->assertGroupsStartInOrder($results, $case);
            $this->assertRanksFollowFisPoints($results, $athletes, $case);

            $shuffled = $athletes;
            shuffle($shuffled);
            $this->assertSame($drawn, (new DrawEngine)->draw(StartList::normalize($shuffled), $rules, $seed), "case $case: input order changed the draw");
        }

        $this->assertLessThan(self::PROPERTY_CASES / 4, $refusedBoundaryTies, 'too few start lists were drawn to prove anything');
    }

    /**
     * Athletes with FIS points from a small range, so ties are common; about one in
     * eight has no points (unseeded).
     *
     * @return list<array<string, mixed>>
     */
    private function randomAthletes(int $size): array
    {
        $athletes = [];
        foreach (range(1, $size) as $index) {
            $athlete = [
                'fis_code' => (string) (6600000 + $index),
                'name' => "R$index",
                'birth_year' => 1995 + $index % 10,
                'nation' => 'SUI',
            ];
            if (mt_rand(1, 8) !== 1) {
                $athlete['fis_points'] = mt_rand(0, max(3, intdiv($size, 2))) * 1.5;
            }
            $athletes[] = $athlete;
        }

        return $athletes;
    }

    /**
     * One to four contiguous groups from rank 1, the last one open-ended, each in a random order.
     *
     * @return list<array<string, mixed>>
     */
    private function randomGroups(int $size): array
    {
        $orders = ['random', 'by_seeding', 'reverse_seeding'];
        $groups = [];
        $from = 1;
        $groupCount = mt_rand(1, 4);
        for ($group = 1; $group < $groupCount; $group++) {
            $lastRank = $from + mt_rand(0, max(1, intdiv($size, 3)));
            $groups[] = ['from' => $from, 'to' => $lastRank, 'order' => $orders[mt_rand(0, 2)]];
            $from = $lastRank + 1;
        }
        $groups[] = ['from' => $from, 'to' => null, 'order' => $orders[mt_rand(0, 2)]];

        return $groups;
    }

    /** @param  list<array<string, mixed>>  $results */
    private function assertGroupsStartInOrder(array $results, int $case): void
    {
        $positionInGroup = [];
        foreach ($results as $index => $row) {
            if ($index > 0) {
                $this->assertGreaterThanOrEqual($results[$index - 1]['group'], $row['group'], "case $case: a group started before the one in front of it finished");
            }
            $positionInGroup[$row['group']][] = $row['position_in_group'];
        }
        foreach ($positionInGroup as $group => $positions) {
            $this->assertSame(range(1, count($positions)), $positions, "case $case: positions in group $group");
        }
    }

    /**
     * Groups take ranks in blocks (every rank in a group is better than every rank in the
     * next), a better rank never has more FIS points, and unseeded athletes rank last.
     *
     * @param  list<array<string, mixed>>  $results
     * @param  list<array<string, mixed>>  $athletes
     */
    private function assertRanksFollowFisPoints(array $results, array $athletes, int $case): void
    {
        $points = array_column($athletes, 'fis_points', 'fis_code');
        $byRank = $results;
        usort($byRank, fn ($result1, $result2) => $result1['rank'] <=> $result2['rank']);

        $this->assertSame(range(1, count($results)), array_column($byRank, 'rank'), "case $case: ranks 1..n");
        foreach ($byRank as $index => $row) {
            $this->assertSame(isset($points[$row['fis_code']]), $row['seeded'], "case $case: seeded means having FIS points");
            if ($index === 0) {
                continue;
            }
            $previous = $byRank[$index - 1];
            $this->assertGreaterThanOrEqual($previous['group'], $row['group'], "case $case: rank {$row['rank']} is in an earlier group than rank {$previous['rank']}");
            if ($row['seeded']) {
                $this->assertTrue($previous['seeded'], "case $case: an unseeded athlete ranks before a seeded one");
                $this->assertGreaterThanOrEqual($points[$previous['fis_code']], $points[$row['fis_code']], "case $case: rank {$row['rank']} has fewer FIS points than rank {$previous['rank']}");
            }
        }
    }

    // --- uniformity per group size -----------------------------------------

    /** Draws for the per-size uniformity test: 1,000 per cell in the group of 8. */
    private const GROUP_SIZE_DRAWS = 8_000;

    /** Draws for the large unseeded group: about 50 per cell for each athlete followed. */
    private const LARGE_GROUP_DRAWS = 3_000;

    private const LARGE_GROUP_SIZE = 60;

    /**
     * Groups of 1, 2 and 8 in one start list (groups 1-1, 2-3, 4-11, rest): the group of 1
     * always starts first, and in the groups of 2 and 8 each athlete takes each position
     * equally often.
     */
    public function test_positions_are_uniform_in_groups_of_one_two_and_eight(): void
    {
        $athletes = StartList::normalize($this->athletes(14));
        $rules = RuleSet::resolve(null, [
            ['from' => 1, 'to' => 1],
            ['from' => 2, 'to' => 3],
            ['from' => 4, 'to' => 11],
            ['from' => 12, 'to' => null],
        ]);
        $counts = [];

        for ($index = 0; $index < self::GROUP_SIZE_DRAWS; $index++) {
            $results = (new DrawEngine)->draw($athletes, $rules, hash('sha256', "group-size-$index"))['results'];
            $this->assertSame(1, $results[0]['rank'], 'the group of 1 is always its one athlete, first');
            foreach ($results as $row) {
                $counts[$row['group']][$row['rank']][$row['position_in_group']] = ($counts[$row['group']][$row['rank']][$row['position_in_group']] ?? 0) + 1;
            }
        }

        $this->assertSame([1 => [1 => self::GROUP_SIZE_DRAWS]], $counts[1]);
        $this->assertUniformPositions($counts[2], range(2, 3), self::GROUP_SIZE_DRAWS, 'group of 2');
        $this->assertUniformPositions($counts[3], range(4, 11), self::GROUP_SIZE_DRAWS, 'group of 8');
    }

    /**
     * 60 athletes without FIS points all go to the last group. Following the first, a
     * middle and the last athlete (by FIS code), each lands on each of the 60 positions
     * equally often.
     */
    public function test_positions_are_uniform_in_a_large_unseeded_group(): void
    {
        $athletes = array_map(function (array $athlete) {
            unset($athlete['fis_points']);

            return $athlete;
        }, $this->athletes(self::LARGE_GROUP_SIZE));
        $athletes = StartList::normalize($athletes);
        $rules = RuleSet::resolve(null, null);
        $followed = [6540001, 6540030, 6540060];
        $counts = [];

        for ($index = 0; $index < self::LARGE_GROUP_DRAWS; $index++) {
            foreach ((new DrawEngine)->draw($athletes, $rules, hash('sha256', "large-group-$index"))['results'] as $row) {
                $this->assertFalse($row['seeded']);
                if (in_array((int) $row['fis_code'], $followed, true)) {
                    $counts[$row['fis_code']][$row['position_in_group']] = ($counts[$row['fis_code']][$row['position_in_group']] ?? 0) + 1;
                }
            }
        }

        $expected = self::LARGE_GROUP_DRAWS / self::LARGE_GROUP_SIZE;
        foreach ($counts as $fisCode => $positions) {
            $chi2 = 0.0;
            foreach (range(1, self::LARGE_GROUP_SIZE) as $position) {
                $chi2 += (($positions[$position] ?? 0) - $expected) ** 2 / $expected;
            }
            $this->assertLessThan(self::CHI_SQUARE_999[59], $chi2, "athlete $fisCode: chi-square $chi2 with 59 degrees of freedom");
        }
    }

    /**
     * @param  array<int, array<int, int>>  $counts  rank => position => times
     * @param  list<int>  $ranks  the ranks in the group
     */
    private function assertUniformPositions(array $counts, array $ranks, int $draws, string $label): void
    {
        $size = count($ranks);
        $expected = $draws / $size;
        $chi2 = 0.0;
        foreach ($ranks as $rank) {
            foreach (range(1, $size) as $position) {
                $chi2 += (($counts[$rank][$position] ?? 0) - $expected) ** 2 / $expected;
            }
        }
        // Each draw puts exactly one athlete on each position, so the n x n cells are not
        // independent: the plain sum is (n/(n-1)) times a chi-square with (n-1)^2 degrees of
        // freedom. Scaled back, a group of 2 is tested as fairly as a group of 8.
        $chi2 *= ($size - 1) / $size;
        $degreesOfFreedom = ($size - 1) ** 2;
        $this->assertLessThan(self::CHI_SQUARE_999[$degreesOfFreedom], $chi2, "$label: chi-square $chi2 with $degreesOfFreedom degrees of freedom");
    }

    /** @return list<array<string, mixed>> */
    private function athletes(int $count): array
    {
        return array_map(fn ($index) => [
            'fis_code' => (string) (6540000 + $index),
            'name' => "A$index",
            'birth_year' => 1999,
            'nation' => 'AUT',
            'fis_points' => $index * 3,
        ], range(1, $count));
    }
}
