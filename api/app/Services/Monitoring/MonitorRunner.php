<?php

namespace App\Services\Monitoring;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\NotificationKind;
use App\Models\Incident;
use App\Models\Monitor;
use App\Repositories\Database;
use App\Repositories\MonitoringRepository;
use Throwable;

/**
 * Runs every monitor and turns results into incidents and notifications, with
 * deduplication:
 *
 * - failure_threshold consecutive failures (default 2) open ONE incident; the
 *   unique index on incidents(monitor_id, open_flag) makes a second open one impossible;
 * - each recipient gets ONE "opened" message per channel; the unique index on
 *   alert_notifications(incident, recipient, channel, kind) holds even if two workers race;
 * - while it stays open nothing else is sent, apart from one reminder after 30 minutes
 *   if nobody acknowledged it;
 * - recovery_threshold consecutive passes (default 3) resolve it and send one
 *   "resolved" message; the next failure opens a new incident.
 */
class MonitorRunner
{
    /** An open incident nobody acknowledged is sent once more after this long. */
    public const REMINDER_AFTER_MINUTES = 30;

    public function __construct(
        private readonly HealthChecks $checks,
        private readonly AlertSender $sender,
        private readonly MonitoringRepository $monitoring,
        private readonly Database $db,
    ) {}

    /** @return array<string, HealthState> monitor key => state */
    public function runAll(): array
    {
        $states = [];
        foreach ($this->monitoring->monitors() as $monitor) {
            $states[$monitor->key->value] = $this->runOne($monitor);
        }
        $this->sender->sendQueued();

        return $states;
    }

    public function runOne(Monitor $monitor): HealthState
    {
        try {
            $this->checks->run($monitor->key);
            $this->pass($monitor);
        } catch (Throwable $e) {
            $this->fail($monitor, $e->getMessage());
        }
        $this->remind($monitor);

        return $this->monitoring->findMonitor($monitor->id)->state;
    }

    public function pass(Monitor $monitor): void
    {
        $this->db->transaction(function () use ($monitor) {
            $m = $this->monitoring->findMonitorForUpdate($monitor->id);
            $m->consecutive_failures = 0;
            $m->consecutive_passes++;
            $m->last_checked_at = now();
            if ($m->state === HealthState::Failing && $m->consecutive_passes >= $m->recovery_threshold) {
                $m->state = HealthState::Ok;
                if ($incident = $this->monitoring->openIncident($m->id)) {
                    $this->monitoring->updateIncident($incident, ['open_flag' => null, 'resolved_at' => now()]);
                    $this->queue($incident, NotificationKind::Resolved);
                }
            }
            $this->monitoring->saveMonitor($m);
        });
    }

    public function fail(Monitor $monitor, string $error): void
    {
        $this->db->transaction(function () use ($monitor, $error) {
            $m = $this->monitoring->findMonitorForUpdate($monitor->id);
            $m->consecutive_passes = 0;
            $m->consecutive_failures++;
            $m->last_checked_at = now();
            $m->last_error = $error;

            $incident = $this->monitoring->openIncident($m->id);
            if ($incident) {
                $this->monitoring->updateIncident($incident, ['last_error' => $error, 'check_failures' => $incident->check_failures + 1]);
            } elseif ($m->consecutive_failures >= $m->failure_threshold) {
                $m->state = HealthState::Failing;
                $incident = $this->monitoring->createIncident([
                    'monitor_id' => $m->id, 'open_flag' => true, 'severity' => $m->severity,
                    'opened_at' => now(), 'last_error' => $error, 'check_failures' => $m->consecutive_failures,
                ]);
                $this->queue($incident, NotificationKind::Opened);
            }
            $this->monitoring->saveMonitor($m);
        });
    }

    private function remind(Monitor $monitor): void
    {
        $incident = $this->monitoring->openIncident($monitor->id);
        if ($incident && ! $incident->acknowledged_at && $incident->opened_at->lt(now()->subMinutes(self::REMINDER_AFTER_MINUTES))) {
            $this->queue($incident, NotificationKind::Reminder);
        }
    }

    private function queue(Incident $incident, NotificationKind $kind): void
    {
        foreach ($this->monitoring->activeRecipients() as $r) {
            if (! $r->wants($incident->severity)) {
                continue;
            }
            foreach ($r->channels as $channel) {
                // The unique index makes a duplicate impossible, even if two workers race.
                $this->monitoring->queueNotification([
                    'incident_id' => $incident->id, 'recipient_id' => $r->id, 'channel' => $channel, 'kind' => $kind,
                ]);
            }
        }
    }
}
