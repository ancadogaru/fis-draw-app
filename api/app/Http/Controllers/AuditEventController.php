<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanAdminister;
use App\Http\ApiFormat;
use App\Models\AuditEvent;
use App\Repositories\AuditEventRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Admin: the audit trail, newest first, page by page, optionally for one actor. */
class AuditEventController extends Controller
{
    public function index(Request $request, AuditEventRepository $repository, UserCanAdminister $userCanAdminister): JsonResponse
    {
        $userCanAdminister();

        $request->validate([
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ApiFormat::MAX_PER_PAGE],
        ]);

        $events = $repository->paginate($request->query('actor'), ApiFormat::perPage($request));

        return response()->json([
            'data' => collect($events->items())->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'occurred_at' => ApiFormat::timestamp(Carbon::parse($event->occurred_at, 'UTC')),
                'action' => $event->action,
                'actor_label' => $event->actor_label,
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
            ])->values(),
            'meta' => ApiFormat::pageMeta($events),
        ]);
    }

    /** Everyone who appears in the trail, for the filter; events with no actor are "system". */
    public function actors(Request $request, AuditEventRepository $repository, UserCanAdminister $userCanAdminister): JsonResponse
    {
        $userCanAdminister();


        return response()->json([
            'data' => $repository->actors(),
        ]);
    }
}
