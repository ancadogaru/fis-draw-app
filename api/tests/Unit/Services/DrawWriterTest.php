<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\StartList;
use App\Services\DrawWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawWriter::class)]
class DrawWriterTest extends TestCase
{
    /** @return array<string, mixed> */
    private function attributes(): array
    {
        return [
            'id' => 'd1',
            'mode' => 'official',
            'source' => 'automatic',
            'verification' => 'reproducible',
            'created_at' => '2026-12-12 15:00:00.123456+02:00',
            'algorithm' => 'fisher-yates-sha256-v1',
            'start_list_hash' => 'a',
            'rule_set_hash' => 'b',
            'external_source' => 'drand',
            'external_round' => '42',
        ];
    }

    public function test_signed_bundle_has_utc_microsecond_times_and_null_defaults(): void
    {
        $bundle = DrawWriter::signedBundle($this->attributes(), ['2' => '6540002', '1' => '6540001']);

        $this->assertSame('2026-12-12T13:00:00.123456Z', $bundle['created_at']);
        $this->assertNull($bundle['drawn_at']);
        $this->assertSame(42, $bundle['external_round']);
        $this->assertSame(['6540002', '6540001'], $bundle['start_order']);
        $this->assertNull($bundle['seed']);
        $this->assertNull($bundle['supersedes_draw_id']);
    }

    public function test_signed_bundle_ignores_columns_it_does_not_cover(): void
    {
        $bundle = DrawWriter::signedBundle($this->attributes(), []);
        $bundleWithNote = DrawWriter::signedBundle($this->attributes() + ['note' => 'not signed'], []);
        $this->assertSame($bundle, $bundleWithNote);
    }

    public function test_result_rows_join_engine_results_with_the_canonical_and_raw_athletes(): void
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

        $rows = DrawWriter::resultRows($drawn, $canonical, $raw);

        $this->assertSame('{}', $rows[0]['seeding']); // no values: an empty object, not a list
        $this->assertSame('{"fis_points":"1.00"}', $rows[1]['seeding']);
        $this->assertSame('SUI', $rows[1]['nation']);
        $this->assertSame('x', json_decode($rows[1]['input'], true)['team']);
        $this->assertSame(2, $rows[0]['group_index']);
    }
}
