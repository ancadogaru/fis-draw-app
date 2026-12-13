<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Repositories\AuditEventRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Admin: the audit trail, newest first, page by page, optionally for one actor. */
class AuditEventController extends Controller
{
    public function index(Request $request, AuditEventRepository $repository): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $request->validate([
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $events = $repository->paginate($request->query('actor'), (int) $request->query('per_page', 25));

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
    public function actors(Request $request, AuditEventRepository $repository): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'data' => $repository->actors(),
        ]);
    }
}
