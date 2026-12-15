<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanAdminister;
use App\Http\ApiFormat;
use App\Http\Requests\ListAuditEventsRequest;
use App\Services\AuditTrailService;
use Illuminate\Http\JsonResponse;

/** Admin: the audit trail, newest first, page by page, optionally for one actor. */
class AuditEventController extends Controller
{
    public function index(ListAuditEventsRequest $request, AuditTrailService $trail): JsonResponse
    {
        $actor = $request->query('actor');
        $perPage = ApiFormat::perPage($request);

        $events = $trail->list($actor, $perPage);

        return response()->json($events);
    }

    public function actors(AuditTrailService $trail, UserCanAdminister $userCanAdminister): JsonResponse
    {
        $userCanAdminister();

        $actors = $trail->actors();

        return response()->json(['data' => $actors]);
    }
}
