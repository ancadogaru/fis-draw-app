<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\SeedingType;
use App\Models\Athlete;
use App\Repositories\AthleteRepository;
use App\Repositories\RuleSetRepository;
use App\Services\CatalogService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogService::class)]
class CatalogServiceTest extends TestCase
{
    private function athlete(string $code, ?float $points): Athlete
    {
        $athlete = $this->createMock(Athlete::class);
        $athlete->method('only')->willReturn(['fis_code' => $code]);
        $athlete->method('currentSeeding')->willReturn($points === null ? [] : ['fis_points' => $points]);

        return $athlete;
    }

    public function test_athletes_are_ranked_by_points_with_unranked_last(): void
    {
        $athletes = $this->createMock(AthleteRepository::class);
        $athletes->expects($this->once())->method('search')->with(['sector' => 'AL'], $this->anything())
            ->willReturn(new Collection([$this->athlete('NONE', null), $this->athlete('SLOW', 40.0), $this->athlete('FAST', 1.5)]));

        $ranked = (new CatalogService($athletes, $this->createMock(RuleSetRepository::class)))
            ->athletes(['sector' => 'AL'], 'GS');
        $codes = array_column($ranked, 'fis_code');

        $this->assertSame(['FAST', 'SLOW', 'NONE'], $codes);
    }

    public function test_lists_every_seeding_type(): void
    {
        $service = new CatalogService($this->createMock(AthleteRepository::class), $this->createMock(RuleSetRepository::class));

        $types = $service->seedingTypes();

        $this->assertCount(count(SeedingType::cases()), $types);
        $this->assertSame(['key', 'label', 'default_order', 'integer'], array_keys($types[0]));
    }

    public function test_rule_sets_come_from_the_repository(): void
    {
        $all = new Collection(['a']);
        $ruleSets = $this->createMock(RuleSetRepository::class);
        $ruleSets->method('all')->willReturn($all);

        $this->assertSame($all, (new CatalogService($this->createMock(AthleteRepository::class), $ruleSets))->ruleSets());
    }
}
