<?php

namespace App\Services\Monitoring;

use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use Illuminate\Support\Facades\DB;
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
    public function __construct(private readonly HealthChecks $checks, private readonly AlertSender $sender) {}

    /** @return array<string, string> monitor key => state */
    public function runAll(): array
    {
        $states = [];
        foreach (Monitor::orderBy('id')->get() as $monitor) {
            $states[$monitor->key] = $this->runOne($monitor);
        }
        $this->sender->sendQueued();

        return $states;
    }

    public function runOne(Monitor $monitor): string
    {
        try {
            $this->checks->run($monitor->key);
            $this->pass($monitor);
        } catch (Throwable $e) {
            $this->fail($monitor, $e->getMessage());
        }
        $this->remind($monitor);

        return $monitor->refresh()->state;
    }

    public function pass(Monitor $monitor): void
    {
        DB::transaction(function () use ($monitor) {
            $m = Monitor::lockForUpdate()->find($monitor->id);
            $m->consecutive_failures = 0;
            $m->consecutive_passes++;
            $m->last_checked_at = now();
            if ($m->state === 'failing' && $m->consecutive_passes >= $m->recovery_threshold) {
                $m->state = 'ok';
                if ($incident = $m->openIncident()) {
                    $incident->update(['open_flag' => null, 'resolved_at' => now()]);
                    $this->queue($incident, 'resolved');
                }
            }
            $m->save();
        });
    }

    public function fail(Monitor $monitor, string $error): void
    {
        DB::transaction(function () use ($monitor, $error) {
            $m = Monitor::lockForUpdate()->find($monitor->id);
            $m->consecutive_passes = 0;
            $m->consecutive_failures++;
            $m->last_checked_at = now();
            $m->last_error = $error;

            $incident = $m->openIncident();
            if ($incident) {
                $incident->update(['last_error' => $error, 'check_failures' => $incident->check_failures + 1]);
            } elseif ($m->consecutive_failures >= $m->failure_threshold) {
                $m->state = 'failing';
                $incident = Incident::create([
                    'monitor_id' => $m->id, 'open_flag' => true, 'severity' => $m->severity,
                    'opened_at' => now(), 'last_error' => $error, 'check_failures' => $m->consecutive_failures,
                ]);
                $this->queue($incident, 'opened');
            }
            $m->save();
        });
    }

    private function remind(Monitor $monitor): void
    {
        $incident = $monitor->openIncident();
        if ($incident && ! $incident->acknowledged_at && $incident->opened_at->lt(now()->subMinutes(30))) {
            $this->queue($incident, 'reminder');
        }
    }

    private function queue(Incident $incident, string $kind): void
    {
        foreach (AlertRecipient::where('active', true)->get() as $r) {
            if (! $r->wants($incident->severity)) {
                continue;
            }
            foreach ($r->channels as $channel) {
                // insertOrIgnore + the unique index: a duplicate is silently impossible.
                AlertNotification::insertOrIgnore([
                    'incident_id' => $incident->id, 'recipient_id' => $r->id, 'channel' => $channel,
                    'kind' => $kind, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
