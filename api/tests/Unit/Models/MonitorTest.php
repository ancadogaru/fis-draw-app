<?php

namespace Tests\Unit\Models;

use App\Models\Incident;
use App\Models\Monitor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Monitor::class)]
class MonitorTest extends TestCase
{
    use RefreshDatabase;

    private function incident(Monitor $m, ?bool $open): Incident
    {
        return Incident::create(['monitor_id' => $m->id, 'open_flag' => $open, 'severity' => 'critical', 'opened_at' => now(), 'check_failures' => 2]);
    }

    public function test_open_incident_ignores_resolved_ones(): void
    {
        $m = Monitor::create(['key' => 'database', 'name' => 'DB']);
        $this->assertNull($m->openIncident());
        $this->incident($m, null);
        $this->assertNull($m->openIncident());
        $open = $this->incident($m, true);
        $this->assertTrue($m->openIncident()->is($open));
    }

    public function test_a_monitor_can_have_only_one_open_incident(): void
    {
        $m = Monitor::create(['key' => 'database', 'name' => 'DB']);
        $this->incident($m, true);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->incident($m, true);
    }
}
