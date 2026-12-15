<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanAdminister;
use App\Services\OperationsOverviewService;
use Illuminate\Http\JsonResponse;

/** Admin view of what went wrong: incidents, draw failures, the spool and the audit chain. */
class OperationsController extends Controller
{
    public function __invoke(OperationsOverviewService $operations, UserCanAdminister $userCanAdminister): JsonResponse
    {
        $userCanAdminister();

        $overview = $operations->overview();

        return response()->json($overview);
    }
}
