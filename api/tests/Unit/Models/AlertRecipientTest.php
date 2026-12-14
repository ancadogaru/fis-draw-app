<?php

namespace Tests\Unit\Models;

use App\Domain\Monitoring\Severity;
use App\Models\AlertRecipient;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AlertRecipient::class)]
class AlertRecipientTest extends TestCase
{
    public function test_warning_recipients_get_everything_critical_ones_only_critical(): void
    {
        $all = new AlertRecipient(['min_severity' => Severity::Warning]);
        $critical = new AlertRecipient(['min_severity' => Severity::Critical]);

        $this->assertTrue($all->wants(Severity::Warning));
        $this->assertTrue($all->wants(Severity::Critical));
        $this->assertFalse($critical->wants(Severity::Warning));
        $this->assertTrue($critical->wants(Severity::Critical));
    }
}
