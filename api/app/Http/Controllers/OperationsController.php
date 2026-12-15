<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanAdminister;
use App\Repositories\AuditEventRepository;
use App\Repositories\DrawFailureRepository;
use App\Repositories\MonitoringRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Failures\FailureRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Admin view of what went wrong: incidents, draw failures, the spool and the audit chain. */
class OperationsController extends Controller
{
    /** How many incidents and failures the page shows. */
    private const LATEST = 50;

    public function __invoke(
        Request $request,
        AuditLogger $audit,
        AuditEventRepository $events,
        DrawFailureRepository $failures,
        MonitoringRepository $monitoring,
        UserCanAdminister $userCanAdminister,
    ): JsonResponse {
        $userCanAdminister();

        $spool = FailureRecorder::spoolPath();

        return response()->json([
            'incidents' => $monitoring->latestIncidents(self::LATEST),
            'draw_failures' => $failures->latest(self::LATEST),
            'spool_lines' => is_file($spool) ? count(array_filter(file($spool))) : 0,
            'audit' => [
                'events' => $events->count(),
                'head' => $audit->head(),
                'first_broken_row' => $audit->verify(),
            ],
        ]);
    }
}
