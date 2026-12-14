<?php

namespace Tests\Unit\Domain\Monitoring;

use App\Domain\Monitoring\Severity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Severity::class)]
class SeverityTest extends TestCase
{
    public function test_a_warning_threshold_includes_everything_a_critical_one_only_critical(): void
    {
        $this->assertTrue(Severity::Warning->includes(Severity::Warning));
        $this->assertTrue(Severity::Warning->includes(Severity::Critical));
        $this->assertFalse(Severity::Critical->includes(Severity::Warning));
        $this->assertTrue(Severity::Critical->includes(Severity::Critical));
    }
}
