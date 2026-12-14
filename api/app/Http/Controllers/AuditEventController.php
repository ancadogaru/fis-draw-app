<?php

namespace App\Http\Controllers;

use App\Http\ApiFormat;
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
        $request->validate([
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ApiFormat::MAX_PER_PAGE],
        ]);

        $events = $repository->paginate($request->query('actor'), ApiFormat::perPage($request));

        return response()->json([
            'data' => collect($events->items())->map(fn (AuditEvent $e) => [
                'id' => $e->id,
                'occurred_at' => ApiFormat::timestamp(Carbon::parse($e->occurred_at, 'UTC')),
                'action' => $e->action,
                'actor_label' => $e->actor_label,
                'subject_type' => $e->subject_type,
                'subject_id' => $e->subject_id,
            ])->values(),
            'meta' => ApiFormat::pageMeta($events),
        ]);
    }

    /** Everyone who appears in the trail, for the filter; events with no actor are "system". */
    public function actors(Request $request, AuditEventRepository $repository): JsonResponse
    {

        return response()->json([
            'data' => $repository->actors(),
        ]);
    }
}
