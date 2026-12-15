<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\SignedBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SignedBundle::class)]
class SignedBundleTest extends TestCase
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

    public function test_has_utc_microsecond_times_and_null_defaults(): void
    {
        $bundle = SignedBundle::of($this->attributes(), ['2' => '6540002', '1' => '6540001']);

        $this->assertSame('2026-12-12T13:00:00.123456Z', $bundle['created_at']);
        $this->assertNull($bundle['drawn_at']);
        $this->assertSame(42, $bundle['external_round']);
        $this->assertSame(['6540002', '6540001'], $bundle['start_order']);
        $this->assertNull($bundle['seed']);
        $this->assertNull($bundle['supersedes_draw_id']);
    }

    public function test_ignores_columns_it_does_not_cover(): void
    {
        $bundle = SignedBundle::of($this->attributes(), []);
        $bundleWithNote = SignedBundle::of($this->attributes() + ['note' => 'not signed'], []);

        $this->assertSame($bundle, $bundleWithNote);
    }
}
