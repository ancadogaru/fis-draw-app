<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\ImportFisAthletes;
use App\Models\Athlete;
use App\Models\AthleteSeeding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ImportFisAthletes::class)]
class ImportFisAthletesTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_the_fixture_with_points_in_athlete_seedings(): void
    {
        $this->artisan('fis:import')->assertSuccessful();

        $this->assertSame(40, Athlete::count());
        $this->assertSame(34, AthleteSeeding::where('type', 'fis_points')->count());
        $row = AthleteSeeding::firstOrFail();
        $this->assertSame('Example FIS points list 2026/27 no. 1', $row->list_name);
        $this->assertSame('GS', $row->discipline);
        $this->assertSame('2026-10-15', $row->valid_from->toDateString());
    }

    public function test_reimporting_the_same_list_does_not_duplicate(): void
    {
        $this->artisan('fis:import')->assertSuccessful();
        $this->artisan('fis:import')->assertSuccessful();
        $this->assertSame(34, AthleteSeeding::count());
    }

    public function test_a_new_list_adds_rows_and_any_seeding_type_is_read(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ath').'.json';
        file_put_contents($file, json_encode(['list_name' => 'WCSL 2026', 'valid_from' => '2026-11-20', 'discipline' => 'GS', 'athletes' => [
            ['fis_code' => '1', 'name' => 'A', 'birth_year' => 2000, 'nation' => 'sui', 'fis_points' => 4.5, 'seeding' => ['wcsl_points' => 300]],
        ]]));
        $this->artisan('fis:import', ['--file' => $file])->assertSuccessful();
        unlink($file);

        $athlete = Athlete::with('seedings')->where('fis_code', '1')->firstOrFail();
        $this->assertSame('SUI', $athlete->nation);
        $this->assertSame(['fis_points' => 4.5, 'wcsl_points' => 300.0], $athlete->currentSeeding('GS'));
    }

    public function test_a_missing_file_fails(): void
    {
        $this->artisan('fis:import', ['--file' => '/nonexistent.json'])->assertFailed();
    }
}
