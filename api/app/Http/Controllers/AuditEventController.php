<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanAdminister;
use App\Http\ApiFormat;
use App\Services\AuditTrailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Admin: the audit trail, newest first, page by page, optionally for one actor. */
class AuditEventController extends Controller
{
    public function index(Request $request, AuditTrailService $trail, UserCanAdminister $userCanAdminister): JsonResponse
    {
        $userCanAdminister();

        $request->validate([
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ApiFormat::MAX_PER_PAGE],
        ]);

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
