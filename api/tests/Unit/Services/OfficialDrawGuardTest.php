<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\DrawMode;
use App\Services\DrawConflict;
use App\Services\OfficialDrawGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(OfficialDrawGuard::class)]
class OfficialDrawGuardTest extends TestCase
{
    use RefreshDatabase;

    private const COMPETITION = ['codex' => '5012', 'date' => '2026-12-20'];

    private function existingDraw(string $mode = 'official'): string
    {
        $this->fakeDrand();
        Sanctum::actingAs($this->official());

        return $this->postJson('/draws', ['athletes' => $this->athletes(10), 'mode' => $mode, 'competition' => self::COMPETITION])
            ->assertCreated()->json('id');
    }

    public function test_a_second_official_draw_for_the_same_competition_is_a_conflict(): void
    {
        $this->existingDraw();
        $this->expectException(DrawConflict::class);
        app(OfficialDrawGuard::class)->assertNoOfficialDraw(DrawMode::Official, self::COMPETITION, null);
    }

    public function test_superseding_the_existing_draw_is_allowed(): void
    {
        $id = $this->existingDraw();
        app(OfficialDrawGuard::class)->assertNoOfficialDraw(DrawMode::Official, self::COMPETITION, $id);
        $this->addToAssertionCount(1);
    }

    public function test_another_date_test_mode_or_no_codex_is_allowed(): void
    {
        $this->existingDraw();
        $guard = app(OfficialDrawGuard::class);
        $guard->assertNoOfficialDraw(DrawMode::Official, ['codex' => '5012', 'date' => '2026-12-21'], null);
        $guard->assertNoOfficialDraw(DrawMode::Test, self::COMPETITION, null);
        $guard->assertNoOfficialDraw(DrawMode::Official, null, null);
        $this->addToAssertionCount(3);
    }

    public function test_test_draws_do_not_block_an_official_one(): void
    {
        $this->existingDraw('test');
        app(OfficialDrawGuard::class)->assertNoOfficialDraw(DrawMode::Official, self::COMPETITION, null);
        $this->addToAssertionCount(1);
    }

    public function test_without_a_date_the_codex_is_unique_within_the_fis_season(): void
    {
        $this->travelTo('2026-12-12 10:00:00');
        $this->fakeDrand();
        Sanctum::actingAs($this->official());
        $id = $this->postJson('/draws', ['athletes' => $this->athletes(5), 'mode' => 'official', 'competition' => ['codex' => '7001']])
            ->assertCreated()->json('id');
        $guard = app(OfficialDrawGuard::class);

        $this->travelTo('2027-06-30 10:00:00');
        try {
            $guard->assertNoOfficialDraw(DrawMode::Official, ['codex' => '7001'], null);
            $this->fail('Expected a conflict in the same season.');
        } catch (DrawConflict) {
            $this->addToAssertionCount(1);
        }

        $this->travelTo('2027-07-01 10:00:00'); // next season: the codex is reused
        $guard->assertNoOfficialDraw(DrawMode::Official, ['codex' => '7001'], null);
        $this->assertNotNull($id);
    }
}
