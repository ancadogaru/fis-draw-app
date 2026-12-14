<?php

namespace Tests\Unit\Services\Monitoring;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use App\Domain\Monitoring\NotificationKind;
use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use App\Services\Failures\FailureRecorder;
use App\Services\Monitoring\AlertSender;
use App\Services\Monitoring\MonitorRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(MonitorRunner::class)]
class MonitorRunnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_are_deduplicated_and_reset_when_the_service_recovers(): void
    {
        $monitor = Monitor::create(['key' => MonitorKey::Database, 'name' => 'Database reachable']);
        AlertRecipient::create(['name' => 'On call', 'email' => 'oncall@example.test', 'phone' => '+41790000000', 'channels' => ['email', 'sms']]);
        $runner = app(MonitorRunner::class);
        $sender = app(AlertSender::class);

        $runner->fail($monitor, 'down');
        $this->assertSame(0, Incident::count(), 'one failure is not enough');

        $runner->fail($monitor, 'down');
        $this->assertSame(1, Incident::count());
        $this->assertSame(2, AlertNotification::where('kind', NotificationKind::Opened)->count()); // email + sms
        $this->assertSame(2, $sender->sendQueued());

        foreach (range(1, 10) as $attempt) {
            $runner->fail($monitor, "still down $attempt");
        }
        $this->assertSame(1, Incident::count());
        $this->assertSame(2, AlertNotification::count(), 'nothing new while the incident is open');
        $this->assertSame(0, $sender->sendQueued());

        $runner->pass($monitor);
        $runner->pass($monitor);
        $this->assertNotNull(Incident::first()->open_flag, 'two passes do not resolve yet');
        $runner->pass($monitor);
        $this->assertNull(Incident::first()->open_flag);
        $this->assertSame(2, AlertNotification::where('kind', NotificationKind::Resolved)->count());
        $this->assertSame(HealthState::Ok, $monitor->refresh()->state);

        $runner->fail($monitor, 'down again');
        $runner->fail($monitor, 'down again');
        $this->assertSame(2, Incident::count(), 'a new outage is a new incident');
        $this->assertSame(4, AlertNotification::where('kind', NotificationKind::Opened)->count());
    }

    public function test_one_reminder_after_30_minutes_unacknowledged(): void
    {
        $monitor = Monitor::create(['key' => MonitorKey::Spool, 'name' => 'Spool empty', 'failure_threshold' => 1]);
        AlertRecipient::create(['name' => 'On call', 'email' => 'oncall@example.test', 'channels' => ['email']]);
        $runner = app(MonitorRunner::class);
        file_put_contents(FailureRecorder::spoolPath(), "{}\n");

        $runner->runOne($monitor);
        $this->travel(31)->minutes();
        $runner->runOne($monitor);
        $runner->runOne($monitor);

        $this->assertSame(1, AlertNotification::where('kind', NotificationKind::Reminder)->count());
        unlink(FailureRecorder::spoolPath());
    }

    public function test_run_all_runs_every_monitor_and_reports_its_state(): void
    {
        $this->fakeDrand();
        Monitor::create(['key' => MonitorKey::Database, 'name' => 'Database']);
        Monitor::create(['key' => MonitorKey::AuditChain, 'name' => 'Audit chain', 'failure_threshold' => 1]);
        $this->assertSame(['database' => HealthState::Ok, 'audit_chain' => HealthState::Ok], app(MonitorRunner::class)->runAll());
    }

    public function test_an_acknowledged_incident_gets_no_reminder(): void
    {
        $monitor = Monitor::create(['key' => MonitorKey::Spool, 'name' => 'Spool empty', 'failure_threshold' => 1]);
        AlertRecipient::create(['name' => 'On call', 'email' => 'oncall@example.test', 'channels' => ['email']]);
        $runner = app(MonitorRunner::class);
        $runner->fail($monitor, 'down');
        Incident::first()->update(['acknowledged_at' => now()]);

        $this->travel(31)->minutes();
        $runner->fail($monitor, 'down');
        $this->assertSame(0, AlertNotification::where('kind', NotificationKind::Reminder)->count());
    }
}
