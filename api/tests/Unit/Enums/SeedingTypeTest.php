<?php

namespace Tests\Unit\Enums;

use App\Enums\SeedingType;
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
            $this->assertContains($type->defaultOrder(), ['asc', 'desc']);
        }
    }

    public function test_lower_is_better_for_fis_points_and_rank(): void
    {
        $this->assertSame('asc', SeedingType::FisPoints->defaultOrder());
        $this->assertSame('asc', SeedingType::Rank->defaultOrder());
        $this->assertSame('desc', SeedingType::WcPoints->defaultOrder());
        $this->assertSame('desc', SeedingType::WcslPoints->defaultOrder());
    }

    public function test_only_rank_is_an_integer(): void
    {
        $this->assertSame([SeedingType::Rank], array_values(array_filter(SeedingType::cases(), fn ($t) => $t->isInteger())));
    }
}
