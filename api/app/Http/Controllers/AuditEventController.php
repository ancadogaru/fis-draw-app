<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Admin: the audit trail, newest first, page by page, optionally for one actor. */
class AuditEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $request->validate([
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $events = AuditEvent::query()
            ->when($request->filled('actor'), fn ($q) => $request->query('actor') === 'system'
                ? $q->where(fn ($q) => $q->whereNull('actor_label')->orWhere('actor_label', 'system'))
                : $q->where('actor_label', $request->query('actor')))
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'data' => $events->map(fn (AuditEvent $e) => [
                'id' => $e->id,
                'occurred_at' => Carbon::parse($e->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.up'),
                'action' => $e->action,
                'actor_label' => $e->actor_label,
                'subject_type' => $e->subject_type,
                'subject_id' => $e->subject_id,
            ])->values(),
            'meta' => ['page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'per_page' => $events->perPage(), 'total' => $events->total()],
        ]);
    }

    /** Everyone who appears in the trail, for the filter; events with no actor are "system". */
    public function actors(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'data' => AuditEvent::query()
                ->selectRaw('actor_label, count(*) as events')
                ->groupBy('actor_label')
                ->get()
                ->groupBy(fn ($r) => $r->actor_label ?? 'system')
                ->map(fn ($rows, $actor) => ['actor' => $actor, 'events' => (int) $rows->sum('events')])
                ->sortBy('actor')
                ->values(),
        ]);
    }
}
