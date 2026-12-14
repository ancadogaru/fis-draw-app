<?php

namespace App\Repositories;

use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use Illuminate\Support\Collection;

interface MonitoringRepository
{
    /** @return Collection<int, Monitor> */
    public function monitors(): Collection;

    public function findMonitor(int $id): Monitor;

    public function findMonitorForUpdate(int $id): Monitor;

    public function saveMonitor(Monitor $monitor): void;

    public function openIncident(int $monitorId): ?Incident;

    /** @param  array<string, mixed>  $attributes */
    public function createIncident(array $attributes): Incident;

    /** @param  array<string, mixed>  $attributes */
    public function updateIncident(Incident $incident, array $attributes): void;

    /** @return Collection<int, Incident> newest first, with their monitor */
    public function latestIncidents(int $limit): Collection;

    /** @return Collection<int, AlertRecipient> */
    public function activeRecipients(): Collection;

    /**
     * Queues one notification; a duplicate (same incident, recipient, channel, kind) is ignored.
     *
     * @param  array<string, mixed>  $row
     */
    public function queueNotification(array $row): void;

    /** @return Collection<int, AlertNotification> with incident, monitor and recipient */
    public function queuedNotifications(): Collection;

    /** Moves a queued notification to "sending"; false when another process took it first. */
    public function claimNotification(int $id): bool;

    /** @param  array<string, mixed>  $attributes */
    public function updateNotification(AlertNotification $notification, array $attributes): void;
}
