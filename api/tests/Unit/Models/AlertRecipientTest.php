<?php

namespace Tests\Unit\Models;

use App\Models\AlertRecipient;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AlertRecipient::class)]
class AlertRecipientTest extends TestCase
{
    public function test_warning_recipients_get_everything_critical_ones_only_critical(): void
    {
        $all = new AlertRecipient(['min_severity' => 'warning']);
        $critical = new AlertRecipient(['min_severity' => 'critical']);

        $this->assertTrue($all->wants('warning'));
        $this->assertTrue($all->wants('critical'));
        $this->assertFalse($critical->wants('warning'));
        $this->assertTrue($critical->wants('critical'));
    }
}
