<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Models\Athlete;
use App\Repositories\Eloquent\EloquentAthleteRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentAthleteRepository::class)]
class EloquentAthleteRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentAthleteRepository $athletes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->athletes = new EloquentAthleteRepository;
    }

    private function save(string $code, string $gender, string $sector = 'AL'): Athlete
    {
        return $this->athletes->saveByFisCode($code, ['name' => "A $code", 'birth_year' => 2000, 'nation' => 'SUI', 'gender' => $gender, 'sector' => $sector, 'source' => 'fixture']);
    }

    public function test_save_by_fis_code_creates_then_updates(): void
    {
        $this->save('1', 'M');
        $this->save('1', 'W');

        $this->assertSame(1, Athlete::count());
        $this->assertSame('W', Athlete::first()->gender);
    }

    public function test_search_filters_by_sector_and_gender_and_limits(): void
    {
        $this->save('1', 'M');
        $this->save('2', 'W');
        $this->save('3', 'M', 'CC');

        $this->assertSame(['1'], $this->athletes->search(['sector' => 'AL', 'gender' => 'M'], 10)->pluck('fis_code')->all());
        $this->assertCount(3, $this->athletes->search([], 10));
        $this->assertCount(2, $this->athletes->search([], 2));
    }

    public function test_save_seeding_updates_the_same_list_entry(): void
    {
        $athlete = $this->save('1', 'M');
        $key = ['type' => 'fis_points', 'discipline' => 'GS', 'list_name' => 'L1'];
        $this->athletes->saveSeeding($athlete, $key, ['value' => 10, 'valid_from' => '2026-07-01', 'source' => 'fixture']);
        $this->athletes->saveSeeding($athlete, $key, ['value' => 12, 'valid_from' => '2026-07-01', 'source' => 'fixture']);

        $this->assertSame(1, $athlete->seedings()->count());
        $this->assertEquals(12, $athlete->seedings()->first()->value);
    }
}
