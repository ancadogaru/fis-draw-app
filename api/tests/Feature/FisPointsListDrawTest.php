<?php

namespace Tests\Feature;

use App\Services\FisApi\ZipFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * From a FIS points list to a stored draw, the way a race office does it:
 * fis:import --api reads the public points-list feed (HTTP faked, no network), GET /athletes
 * lists the men's GS points, POST /draws draws them into the default groups 1-7, 8-15
 * and the rest, and GET /draws/{id} returns the same draw.
 *
 * The feed is the committed tests/fixtures/fis-points-list-AL.zip with a full field of
 * competitors added in the same CSV layout: 30 men with GS points (two of them tied),
 * men with SL points only, women and a team row, which the import must leave out.
 */
class FisPointsListDrawTest extends TestCase
{
    use RefreshDatabase;

    private const GS_MEN = 30;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
    }

    public function test_a_points_list_is_imported_drawn_into_groups_by_fis_points_and_read_back(): void
    {
        Http::fake(['api.fis-ski.com/data-feeds/fis-points-lists/normal/AL/download*' => Http::response($this->pointsListFeed(), 200, ['Content-Type' => 'application/zip'])]);
        $this->artisan('fis:import', [
            '--api' => true,
            '--discipline' => 'GS',
            '--gender' => 'M',
            '--date' => '2026-12-01',
        ])->assertSuccessful();

        Sanctum::actingAs($this->official());
        $athletes = $this->getJson('/athletes?gender=M&discipline=GS')->assertOk()->json('data');
        $withPoints = array_values(array_filter($athletes, fn ($athlete) => isset($athlete['fis_points'])));
        $this->assertCount(self::GS_MEN + 2, $withPoints, 'the 30 added men and the 2 from the committed list');

        $created = $this->postJson('/draws', ['athletes' => $withPoints, 'mode' => 'test'])->assertCreated()->json();

        $this->assertSame($created, $this->getJson('/draws/'.$created['id'])->assertOk()->json());
        $this->assertSame(range(1, count($withPoints)), array_column($created['athletes'], 'start_order'));
        $this->assertGroupsFollowFisPoints($created['athletes']);
    }

    /**
     * Group 1 holds the 7 best FIS points, group 2 the next 8, group 3 the rest, and each
     * group starts after the one before it.
     *
     * @param  list<array<string, mixed>>  $drawn
     */
    private function assertGroupsFollowFisPoints(array $drawn): void
    {
        $byPoints = $drawn;
        usort($byPoints, fn ($athlete1, $athlete2) => $athlete1['fis_points'] <=> $athlete2['fis_points']);
        foreach ($byPoints as $index => $athlete) {
            $place = $index + 1;
            $expectedGroup = $place <= 7 ? 1 : ($place <= 15 ? 2 : 3);
            $this->assertSame($expectedGroup, $athlete['group'], "{$athlete['name']} ({$athlete['fis_points']} points) is in the wrong group");
        }

        $groups = array_column($drawn, 'group');
        $sorted = $groups;
        sort($sorted);
        $this->assertSame($sorted, $groups, 'a group starts before the one in front of it has finished');
    }

    /** The committed feed with a full field of competitors added. */
    private function pointsListFeed(): string
    {
        $files = ZipFiles::read((string) file_get_contents(base_path('tests/fixtures/fis-points-list-AL.zip')));
        $competitorsFile = $this->fileEndingWith($files, 'com.csv');
        $pointsFile = $this->fileEndingWith($files, 'pts.csv');

        $nations = ['AUT', 'SUI', 'NOR', 'ITA', 'FRA', 'USA', 'SLO', 'GER'];
        $recordId = 100;
        for ($index = 1; $index <= self::GS_MEN; $index++) {
            $competitorId = 5000 + $index;
            $step = $index === 4 ? 3 : $index; // the 3rd and 4th added men tie, inside group 1
            $points = number_format(5 + $step * 3.05, 2, '.', '');
            $files[$competitorsFile] .= "$competitorId\tAL\t".(6550000 + $index)."\tRACER\tNumber$index\tM\t".(1995 + $index % 10)."-02-03\t".$nations[$index % 8]."\t\t\t\tO\n";
            $files[$pointsFile] .= ($recordId++)."\t474\t$competitorId\tGS\t$points\t$index\t*\t\n";
        }
        foreach ([1, 2] as $index) {
            $competitorId = 6000 + $index;
            $files[$competitorsFile] .= "$competitorId\tAL\t".(6560000 + $index)."\tSLALOM\tOnly$index\tM\t1998-01-01\tAUT\t\t\t\tO\n";
            $files[$pointsFile] .= ($recordId++)."\t474\t$competitorId\tSL\t12.00\t$index\t*\t\n";
        }
        foreach ([1, 2, 3] as $index) {
            $competitorId = 7000 + $index;
            $files[$competitorsFile] .= "$competitorId\tAL\t".(6570000 + $index)."\tRACER\tWoman$index\tW\t2000-01-01\tSUI\t\t\t\tO\n";
            $files[$pointsFile] .= ($recordId++)."\t474\t$competitorId\tGS\t".(4 + $index).".00\t$index\t*\t\n";
        }

        return $this->storedZip($files);
    }

    /** @param  array<string, string>  $files */
    private function fileEndingWith(array $files, string $suffix): string
    {
        foreach (array_keys($files) as $name) {
            if (str_ends_with(strtolower($name), $suffix)) {
                return $name;
            }
        }
        $this->fail("The committed feed has no …$suffix file");
    }

    /**
     * A ZIP archive of uncompressed files: what ZipFiles reads, without the zip extension.
     *
     * @param  array<string, string>  $files  name => contents
     */
    private function storedZip(array $files): string
    {
        $archive = '';
        $directory = '';
        foreach ($files as $name => $contents) {
            $crc = crc32($contents);
            $size = strlen($contents);
            $offset = strlen($archive);
            $archive .= pack('VvvvvvVVVvv', 0x04034B50, 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0).$name.$contents;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset).$name;
        }

        return $archive.$directory.pack('VvvvvVVv', 0x06054B50, 0, 0, count($files), count($files), strlen($directory), strlen($archive), 0);
    }
}
