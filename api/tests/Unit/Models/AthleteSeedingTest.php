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
        $a = Athlete::create(['fis_code' => '1', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'SUI']);
        $s = $a->seedings()->create(['type' => SeedingType::WcslPoints, 'value' => 450, 'list_name' => 'l', 'valid_from' => '2026-11-01'])->fresh();

        $this->assertSame(SeedingType::WcslPoints, $s->type);
        $this->assertSame('450.00', $s->value);
        $this->assertSame('2026-11-01', $s->valid_from->toDateString());
        $this->assertTrue($s->athlete->is($a));
    }

    public function test_one_value_per_athlete_type_discipline_and_list(): void
    {
        $a = Athlete::create(['fis_code' => '1', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'SUI']);
        $row = ['type' => 'fis_points', 'discipline' => 'GS', 'value' => 1, 'list_name' => 'l', 'valid_from' => '2026-11-01'];
        $a->seedings()->create($row);
        $this->expectException(QueryException::class);
        $a->seedings()->create($row);
    }
}
