<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Domain\Monitoring\AlertChannel;
use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use App\Domain\Monitoring\NotificationKind;
use App\Domain\Monitoring\NotificationStatus;
use App\Domain\Monitoring\Severity;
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
        $this->monitor = Monitor::create(['key' => MonitorKey::Database, 'name' => 'DB']);
    }

    private function incident(?bool $open): Incident
    {
        return $this->monitoring->createIncident(['monitor_id' => $this->monitor->id, 'open_flag' => $open, 'severity' => Severity::Critical, 'opened_at' => now(), 'check_failures' => 2]);
    }

    public function test_open_incident_ignores_resolved_ones(): void
    {
        $this->assertNull($this->monitoring->openIncident($this->monitor->id));
        $this->incident(null);
        $this->assertNull($this->monitoring->openIncident($this->monitor->id));
        $open = $this->incident(true);
        $this->assertTrue($open->is($this->monitoring->openIncident($this->monitor->id)));
    }

    public function test_a_monitor_can_have_only_one_open_incident(): void
    {
        $this->incident(true);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->incident(true);
    }

    public function test_monitors_save_and_find(): void
    {
        $lockedMonitor = $this->monitoring->findMonitorForUpdate($this->monitor->id);
        $lockedMonitor->state = HealthState::Failing;
        $this->monitoring->saveMonitor($lockedMonitor);

        $this->assertSame(HealthState::Failing, $this->monitoring->findMonitor($this->monitor->id)->state);
        $this->assertSame([MonitorKey::Database], $this->monitoring->monitors()->pluck('key')->all());
    }

    public function test_update_incident_and_latest_incidents(): void
    {
        $incident = $this->incident(true);
        $this->monitoring->updateIncident($incident, ['open_flag' => null, 'resolved_at' => now()]);

        $latest = $this->monitoring->latestIncidents(10);
        $this->assertNull($latest->first()->open_flag);
        $this->assertSame(MonitorKey::Database, $latest->first()->monitor->key);
    }

    public function test_a_notification_is_queued_once_and_claimed_once(): void
    {
        $recipient = AlertRecipient::create(['name' => 'Ops', 'email' => 'ops@x.test', 'channels' => [AlertChannel::Email], 'active' => true]);
        AlertRecipient::create(['name' => 'Old', 'email' => 'old@x.test', 'channels' => [AlertChannel::Email], 'active' => false]);
        $incident = $this->incident(true);
        $row = ['incident_id' => $incident->id, 'recipient_id' => $recipient->id, 'channel' => AlertChannel::Email, 'kind' => NotificationKind::Opened];

        $this->monitoring->queueNotification($row);
        $this->monitoring->queueNotification($row);

        $this->assertSame(['Ops'], $this->monitoring->activeRecipients()->pluck('name')->all());
        $queued = $this->monitoring->queuedNotifications();
        $this->assertCount(1, $queued);
        $this->assertTrue($this->monitoring->claimNotification($queued->first()->id));
        $this->assertFalse($this->monitoring->claimNotification($queued->first()->id));

        $this->monitoring->updateNotification($queued->first(), ['status' => NotificationStatus::Sent]);
        $this->assertSame(NotificationStatus::Sent, AlertNotification::first()->status);
    }
}
