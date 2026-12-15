<?php

namespace App\Services;

use App\Http\ApiFormat;
use App\Models\AuditEvent;
use App\Repositories\AuditEventRepository;
use Illuminate\Support\Carbon;

/** Read side of the audit trail, shaped for the API. */
class AuditTrailService
{
    public function __construct(private readonly AuditEventRepository $events) {}

    /** @return array{data: mixed, meta: mixed} */
    public function list(?string $actor, int $perPage): array
    {
        $events = $this->events->paginate($actor, $perPage);

        return [
            'data' => collect($events->items())->map(fn (AuditEvent $event) => $this->row($event))->values(),
            'meta' => ApiFormat::pageMeta($events),
        ];
    }

    /** Everyone who appears in the trail, for the filter; events with no actor are "system". */
    /** @return list<array{actor: string, events: int}> */
    public function actors(): array
    {
        return $this->events->actors();
    }

    /** @return array<string, mixed> */
    private function row(AuditEvent $event): array
    {
        return [
            'id' => $event->id,
            'occurred_at' => ApiFormat::timestamp(Carbon::parse($event->occurred_at, 'UTC')),
            'action' => $event->action,
            'actor_label' => $event->actor_label,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
        ];
    }
}
