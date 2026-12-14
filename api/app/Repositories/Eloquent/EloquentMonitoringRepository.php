<?php

namespace App\Repositories\Eloquent;

use App\Domain\Monitoring\NotificationStatus;
use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use App\Repositories\MonitoringRepository;
use BackedEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentMonitoringRepository implements MonitoringRepository
{
    public function monitors(): Collection
    {
        return Monitor::orderBy('id')->get();
    }

    public function findMonitor(int $id): Monitor
    {
        return Monitor::findOrFail($id);
    }

    public function findMonitorForUpdate(int $id): Monitor
    {
        return Monitor::lockForUpdate()->findOrFail($id);
    }

    public function saveMonitor(Monitor $monitor): void
    {
        $monitor->save();
    }

    public function openIncident(int $monitorId): ?Incident
    {
        return Incident::where('monitor_id', $monitorId)->where('open_flag', true)->first();
    }

    /** @param  array<string, mixed>  $attributes */
    public function createIncident(array $attributes): Incident
    {
        return Incident::create($attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function updateIncident(Incident $incident, array $attributes): void
    {
        $incident->update($attributes);
    }

    public function latestIncidents(int $limit): Collection
    {
        return Incident::with('monitor:id,key,name')->orderByDesc('opened_at')->limit($limit)->get();
    }

    public function activeRecipients(): Collection
    {
        return AlertRecipient::where('active', true)->get();
    }

    /** @param  array<string, mixed>  $row */
    public function queueNotification(array $row): void
    {
        // insertOrIgnore + the unique index: a duplicate is silently impossible.
        AlertNotification::insertOrIgnore(array_map(fn ($value) => $value instanceof BackedEnum ? $value->value : $value, $row)
            + ['status' => NotificationStatus::Queued->value, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function queuedNotifications(): Collection
    {
        return AlertNotification::with('incident.monitor', 'recipient')->where('status', NotificationStatus::Queued)->get();
    }

    public function claimNotification(int $id): bool
    {
        return DB::table('alert_notifications')->where('id', $id)->where('status', NotificationStatus::Queued)->update(['status' => NotificationStatus::Sending]) === 1;
    }

    /** @param  array<string, mixed>  $attributes */
    public function updateNotification(AlertNotification $notification, array $attributes): void
    {
        $notification->update($attributes);
    }
}
