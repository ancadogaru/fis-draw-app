<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\ImportFisAthletes;
use App\Models\Athlete;
use App\Models\AthleteSeeding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_api_imports_the_public_points_list_feed(): void
    {
        $archive = (string) file_get_contents(base_path('tests/fixtures/fis-points-list-AL.zip'));
        Http::fake(['api.fis-ski.com/data-feeds/fis-points-lists/normal/AL/download*' => Http::response($archive, 200, ['Content-Type' => 'application/zip'])]);

        $this->artisan('fis:import', [
            '--api' => true,
            '--discipline' => 'GS',
            '--gender' => 'M',
            '--date' => '2026-12-01',
        ])->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'effectiveDate=2026-12-01'));
        $this->assertSame(['6540002', '6540003'], Athlete::orderBy('fis_code')->pluck('fis_code')->all());
        $athlete = Athlete::with('seedings')->where('fis_code', '6540003')->firstOrFail();
        $this->assertSame('DEMO Carl', $athlete->name);
        $this->assertSame(['fis_points' => 3.2], $athlete->currentSeeding('GS'));
        $this->assertSame('22nd FIS points list 2026/27', AthleteSeeding::firstOrFail()->list_name);
    }

    public function test_api_fails_cleanly_when_the_feed_is_refused(): void
    {
        Http::fake(['api.fis-ski.com/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->artisan('fis:import', ['--api' => true])->assertFailed();
        $this->assertSame(0, Athlete::count());
    }
}
