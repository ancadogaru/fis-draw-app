<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use App\Repositories\Eloquent\EloquentMonitoringRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentMonitoringRepository::class)]
class EloquentMonitoringRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentMonitoringRepository $monitoring;

    private Monitor $monitor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monitoring = new EloquentMonitoringRepository;
        $this->monitor = Monitor::create(['key' => 'database', 'name' => 'DB']);
    }

    private function incident(?bool $open): Incident
    {
        return $this->monitoring->createIncident(['monitor_id' => $this->monitor->id, 'open_flag' => $open, 'severity' => 'critical', 'opened_at' => now(), 'check_failures' => 2]);
    }

    public function test_open_incident_ignores_resolved_ones(): void
    {
        $this->assertNull($this->monitoring->openIncident($this->monitor->id));
        $this->incident(null);
        $this->assertNull($this->monitoring->openIncident($this->monitor->id));
        $open = $this->incident(true);
        $this->assertTrue($this->monitoring->openIncident($this->monitor->id)->is($open));
    }

    public function test_a_monitor_can_have_only_one_open_incident(): void
    {
        $this->incident(true);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->incident(true);
    }

    public function test_monitors_save_and_find(): void
    {
        $m = $this->monitoring->findMonitorForUpdate($this->monitor->id);
        $m->state = 'failing';
        $this->monitoring->saveMonitor($m);

        $this->assertSame('failing', $this->monitoring->findMonitor($this->monitor->id)->state);
        $this->assertSame(['database'], $this->monitoring->monitors()->pluck('key')->all());
    }

    public function test_update_incident_and_latest_incidents(): void
    {
        $i = $this->incident(true);
        $this->monitoring->updateIncident($i, ['open_flag' => null, 'resolved_at' => now()]);

        $latest = $this->monitoring->latestIncidents(10);
        $this->assertNull($latest->first()->open_flag);
        $this->assertSame('database', $latest->first()->monitor->key);
    }

    public function test_a_notification_is_queued_once_and_claimed_once(): void
    {
        $r = AlertRecipient::create(['name' => 'Ops', 'email' => 'ops@x.test', 'channels' => ['email'], 'active' => true]);
        AlertRecipient::create(['name' => 'Old', 'email' => 'old@x.test', 'channels' => ['email'], 'active' => false]);
        $i = $this->incident(true);
        $row = ['incident_id' => $i->id, 'recipient_id' => $r->id, 'channel' => 'email', 'kind' => 'opened'];

        $this->monitoring->queueNotification($row);
        $this->monitoring->queueNotification($row);

        $this->assertSame(['Ops'], $this->monitoring->activeRecipients()->pluck('name')->all());
        $queued = $this->monitoring->queuedNotifications();
        $this->assertCount(1, $queued);
        $this->assertTrue($this->monitoring->claimNotification($queued->first()->id));
        $this->assertFalse($this->monitoring->claimNotification($queued->first()->id));

        $this->monitoring->updateNotification($queued->first(), ['status' => 'sent']);
        $this->assertSame('sent', AlertNotification::first()->status);
    }
}
