<?php

namespace Tests\Unit\Domain\Monitoring;

use App\Domain\Monitoring\MonitorKey;
use App\Domain\Monitoring\Severity;
use App\Services\Monitoring\HealthChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MonitorKey::class)]
class MonitorKeyTest extends TestCase
{
    public function test_every_monitor_has_a_label_a_severity_and_a_threshold(): void
    {
        foreach (MonitorKey::cases() as $key) {
            $this->assertNotSame('', $key->label());
            $this->assertInstanceOf(Severity::class, $key->severity());
            $this->assertGreaterThanOrEqual(1, $key->failureThreshold());
        }
    }

    public function test_what_must_never_happen_alerts_on_the_first_failure(): void
    {
        $this->assertSame(1, MonitorKey::DrawFailures->failureThreshold());
        $this->assertSame(1, MonitorKey::AuditChain->failureThreshold());
        $this->assertSame(2, MonitorKey::Database->failureThreshold());
    }

    public function test_the_failure_window_is_in_the_label(): void
    {
        $this->assertStringContainsString((string) HealthChecks::FAILURE_WINDOW_MINUTES, MonitorKey::DrawFailures->label());
        $this->assertSame(Severity::Warning, MonitorKey::Beacon->severity());
        $this->assertSame(Severity::Critical, MonitorKey::Database->severity());
    }
}
