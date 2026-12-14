<?php

namespace Tests\Unit\Domain\Concerns;

use App\Domain\Concerns\HasValues;
use App\Domain\Draw\DrawMode;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(HasValues::class)]
class HasValuesTest extends TestCase
{
    public function test_values_lists_every_case_in_order(): void
    {
        $this->assertSame(['official', 'test'], DrawMode::values());
    }

    public function test_rule_accepts_exactly_the_values(): void
    {
        $this->assertSame('in:official,test', DrawMode::rule());
    }
}
