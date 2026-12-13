<?php

namespace Tests\Unit\Enums;

use App\Enums\HealthState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HealthState::class)]
class HealthStateTest extends TestCase
{
    public function test_of_maps_a_check_result_to_a_state(): void
    {
        $this->assertSame(HealthState::Ok, HealthState::of(true));
        $this->assertSame(HealthState::Failing, HealthState::of(false));
    }
}
