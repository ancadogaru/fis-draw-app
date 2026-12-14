<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\SeedingType;
use App\Domain\Draw\SortOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeedingType::class)]
class SeedingTypeTest extends TestCase
{
    public function test_values_lists_every_case(): void
    {
        $this->assertSame(['fis_points', 'wc_points', 'wcsl_points', 'rank'], SeedingType::values());
    }

    public function test_every_case_has_a_label_and_an_order(): void
    {
        foreach (SeedingType::cases() as $type) {
            $this->assertNotSame('', $type->label());
            $this->assertInstanceOf(SortOrder::class, $type->defaultOrder());
        }
    }

    public function test_lower_is_better_for_fis_points_and_rank(): void
    {
        $this->assertSame(SortOrder::Asc, SeedingType::FisPoints->defaultOrder());
        $this->assertSame(SortOrder::Asc, SeedingType::Rank->defaultOrder());
        $this->assertSame(SortOrder::Desc, SeedingType::WcPoints->defaultOrder());
        $this->assertSame(SortOrder::Desc, SeedingType::WcslPoints->defaultOrder());
    }

    public function test_only_rank_is_an_integer(): void
    {
        $this->assertSame([SeedingType::Rank], array_values(array_filter(SeedingType::cases(), fn ($type) => $type->isInteger())));
    }
}
