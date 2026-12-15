<?php

namespace Tests\Unit\Services\FisApi;

use App\Services\FisApi\FisPointsList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(FisPointsList::class)]
class FisPointsListTest extends TestCase
{
    private function pointsList(): FisPointsList
    {
        return FisPointsList::fromArchive((string) file_get_contents(__DIR__.'/../../../fixtures/fis-points-list-AL.zip'));
    }

    public function test_reads_the_list_name_and_validity(): void
    {
        $this->assertSame('22nd FIS points list 2026/27', $this->pointsList()->name());
        $this->assertSame('2026-11-26', $this->pointsList()->validFrom());
    }

    public function test_athletes_of_one_discipline_and_gender_best_first_without_teams(): void
    {
        $athletes = $this->pointsList()->athletes('GS', 'M', 10);

        $this->assertSame(['6540003', '6540002'], array_column($athletes, 'fis_code'));
        $this->assertSame([
            'fis_code' => '6540003',
            'name' => 'DEMO Carl',
            'birth_year' => 1999,
            'nation' => 'NOR',
            'gender' => 'M',
            'sector' => 'AL',
            'discipline' => 'GS',
            'fis_points' => 3.2,
        ], $athletes[0]);
    }

    public function test_the_limit_keeps_the_best(): void
    {
        $this->assertSame(['6540003'], array_column($this->pointsList()->athletes('GS', 'M', 1), 'fis_code'));
    }

    public function test_an_archive_without_the_points_list_files_is_refused(): void
    {
        $emptyArchive = pack('VvvvvVVv', 0x06054B50, 0, 0, 0, 0, 0, 0, 0);

        $this->expectException(UnexpectedValueException::class);
        FisPointsList::fromArchive($emptyArchive);
    }
}
