<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\DrawResultRows;
use App\Domain\Draw\StartList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawResultRows::class)]
class DrawResultRowsTest extends TestCase
{
    public function test_join_engine_results_with_the_canonical_and_raw_athletes(): void
    {
        $raw = [
            ['fis_code' => 6540001, 'name' => 'A', 'nation' => 'sui', 'birth_year' => 2000, 'fis_points' => 1, 'team' => 'x'],
            ['fis_code' => '6540002', 'name' => 'B', 'nation' => 'AUT', 'birth_year' => 2001],
        ];
        $canonical = StartList::normalize($raw);
        $drawn = [
            ['fis_code' => '6540002', 'rank' => null, 'seeded' => false, 'group' => 2, 'position_in_group' => 1, 'start_order' => 2],
            ['fis_code' => '6540001', 'rank' => 1, 'seeded' => true, 'group' => 1, 'position_in_group' => 1, 'start_order' => 1],
        ];

        $rows = DrawResultRows::from($drawn, $canonical, $raw);

        $this->assertSame('{}', $rows[0]['seeding']); // no values: an empty object, not a list
        $this->assertSame('{"fis_points":"1.00"}', $rows[1]['seeding']);
        $this->assertSame('SUI', $rows[1]['nation']);
        $this->assertSame('x', json_decode($rows[1]['input'], true)['team']);
        $this->assertSame(2, $rows[0]['group_index']);
    }
}
