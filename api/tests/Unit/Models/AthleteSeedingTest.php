<?php

namespace Tests\Unit\Models;

use App\Domain\Draw\SeedingType;
use App\Models\Athlete;
use App\Models\AthleteSeeding;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AthleteSeeding::class)]
class AthleteSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_casts_type_to_the_enum_and_value_to_two_decimals(): void
    {
        $athlete = Athlete::create(['fis_code' => '1', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'SUI']);
        $seeding = $athlete->seedings()->create(['type' => SeedingType::WcslPoints, 'value' => 450, 'list_name' => 'l', 'valid_from' => '2026-11-01'])->fresh();

        $this->assertSame(SeedingType::WcslPoints, $seeding->type);
        $this->assertSame('450.00', $seeding->value);
        $this->assertSame('2026-11-01', $seeding->valid_from->toDateString());
        $this->assertTrue($seeding->athlete->is($athlete));
    }

    public function test_one_value_per_athlete_type_discipline_and_list(): void
    {
        $athlete = Athlete::create(['fis_code' => '1', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'SUI']);
        $row = ['type' => 'fis_points', 'discipline' => 'GS', 'value' => 1, 'list_name' => 'l', 'valid_from' => '2026-11-01'];
        $athlete->seedings()->create($row);
        $this->expectException(QueryException::class);
        $athlete->seedings()->create($row);
    }
}
