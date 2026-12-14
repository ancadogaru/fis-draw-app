<?php

namespace Tests\Unit\Models;

use App\Models\Athlete;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Athlete::class)]
class AthleteTest extends TestCase
{
    use RefreshDatabase;

    private function athlete(): Athlete
    {
        $athlete = Athlete::create(['fis_code' => '6540001', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'SUI']);
        $athlete->seedings()->createMany([
            ['type' => 'fis_points', 'discipline' => null, 'value' => 20, 'list_name' => 'list 1', 'valid_from' => '2026-10-01'],
            ['type' => 'fis_points', 'discipline' => null, 'value' => 15.5, 'list_name' => 'list 2', 'valid_from' => '2026-11-01'],
            ['type' => 'fis_points', 'discipline' => 'GS', 'value' => 9, 'list_name' => 'list 2', 'valid_from' => '2026-11-01'],
            ['type' => 'rank', 'discipline' => null, 'value' => 3, 'list_name' => 'list 2', 'valid_from' => '2026-11-01'],
        ]);

        return $athlete->fresh('seedings');
    }

    public function test_current_seeding_takes_the_latest_list_of_each_type(): void
    {
        $this->assertSame(['fis_points' => 15.5, 'rank' => 3], $this->athlete()->currentSeeding('SL'));
    }

    public function test_discipline_values_win_over_overall_values(): void
    {
        $this->assertSame(9.0, $this->athlete()->currentSeeding('GS')['fis_points']);
    }

    public function test_ranks_are_integers_and_points_floats(): void
    {
        $seeding = $this->athlete()->currentSeeding('GS');
        $this->assertIsInt($seeding['rank']);
        $this->assertIsFloat($seeding['fis_points']);
    }

    public function test_deleting_an_athlete_deletes_their_seedings(): void
    {
        $athlete = $this->athlete();
        $athlete->delete();
        $this->assertDatabaseCount('athlete_seedings', 0);
    }
}
