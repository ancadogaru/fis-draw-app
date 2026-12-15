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
        16 => 39.25,
        36 => 67.99,
        49 => 85.35,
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
