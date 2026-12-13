<?php

namespace App\Http\Controllers;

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
    public function __invoke(
        Request $request,
        AuditLogger $audit,
        AuditEventRepository $events,
        DrawFailureRepository $failures,
        MonitoringRepository $monitoring,
    ): JsonResponse {
        abort_unless($request->user()?->isAdmin(), 403);
        $spool = FailureRecorder::spoolPath();

        return response()->json([
            'incidents' => $monitoring->latestIncidents(50),
            'draw_failures' => $failures->latest(50),
            'spool_lines' => is_file($spool) ? count(array_filter(file($spool))) : 0,
            'audit' => [
                'events' => $events->count(),
                'head' => $audit->head(),
                'first_broken_row' => $audit->verify(),
            ],
        ]);
    }
}
