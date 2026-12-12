<?php

namespace Tests\Unit\Domain\Draw;

use App\Console\Commands\GenerateTestVectors;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\StartList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawEngine::class)]
class DrawEngineTest extends TestCase
{
    private const SEED = 'a3f1c2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    public static function vectors(): array
    {
        $file = json_decode(file_get_contents(__DIR__.'/../../../../../spec/test-vectors.json'), true);

        return array_combine(array_column($file['vectors'], 'name'), array_map(fn ($v) => [$v], $file['vectors']));
    }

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
        $a = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, self::SEED);
        $b = (new DrawEngine)->draw(StartList::normalize(array_reverse($athletes)), $rules, self::SEED);
        $this->assertSame($a, $b);

        $c = (new DrawEngine)->draw(StartList::normalize($athletes), $rules, str_repeat('1', 64));
        $this->assertNotSame(array_column($a['results'], 'fis_code'), array_column($c['results'], 'fis_code'));
    }

    public function test_group_boundaries_are_respected(): void
    {
        $result = (new DrawEngine)->draw(StartList::normalize($this->athletes(25)), RuleSet::resolve(null, null), self::SEED);
        foreach ($result['results'] as $r) {
            $expectedGroup = $r['rank'] <= 7 ? 1 : ($r['rank'] <= 15 ? 2 : 3);
            $this->assertSame($expectedGroup, $r['group'], "rank {$r['rank']}");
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
        foreach ($athletes as $i => $a) {
            $athletes[$i]['wcsl_points'] = 100 * ($i + 1); // the last athlete has the most points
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

    private function athletes(int $n): array
    {
        return array_map(fn ($i) => [
            'fis_code' => (string) (6540000 + $i),
            'name' => "A$i",
            'birth_year' => 1999,
            'nation' => 'AUT',
            'fis_points' => $i * 3,
        ], range(1, $n));
    }
}
