<?php

namespace App\Repositories\Eloquent;

use App\Models\AuditEvent;
use App\Repositories\AuditEventRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EloquentAuditEventRepository implements AuditEventRepository
{
    private const CHUNK = 500;

    public function headForUpdate(): ?string
    {
        return DB::table('audit_events')->orderByDesc('id')->lockForUpdate()->value('row_hash');
    }

    public function head(): ?string
    {
        return DB::table('audit_events')->orderByDesc('id')->value('row_hash');
    }

    /** @param  array<string, mixed>  $row */
    public function append(array $row): AuditEvent
    {
        return AuditEvent::create($row);
    }

    public function cursor(): iterable
    {
        return DB::table('audit_events')->orderBy('id')->lazyById(self::CHUNK);
    }

    public function count(): int
    {
        return AuditEvent::count();
    }

    public function paginate(?string $actor, int $perPage): LengthAwarePaginator
    {
        return AuditEvent::query()
            ->when($actor !== null && $actor !== '', fn ($query) => $actor === AuditEventRepository::SYSTEM_ACTOR
                ? $query->where(fn ($query) => $query->whereNull('actor_label')->orWhere('actor_label', AuditEventRepository::SYSTEM_ACTOR))
                : $query->where('actor_label', $actor))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function actors(): array
    {
        return AuditEvent::query()
            ->selectRaw('actor_label, count(*) as events')
            ->groupBy('actor_label')
            ->get()
            ->groupBy(fn ($event) => $event->actor_label ?? AuditEventRepository::SYSTEM_ACTOR)
            ->map(fn ($rows, $actor) => ['actor' => (string) $actor, 'events' => (int) $rows->sum('events')])
            ->sortBy('actor')
            ->values()
            ->all();
    }
}
