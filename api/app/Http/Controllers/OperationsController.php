<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\DrawFailure;
use App\Models\Incident;
use App\Services\Audit\AuditLogger;
use App\Services\Failures\FailureRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Admin view of what went wrong: incidents, draw failures, the spool and the audit chain. */
class OperationsController extends Controller
{
    public function __invoke(Request $request, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $spool = FailureRecorder::spoolPath();

        return response()->json([
            'incidents' => Incident::with('monitor:id,key,name')->orderByDesc('opened_at')->limit(50)->get(),
            'draw_failures' => DrawFailure::orderByDesc('occurred_at')->limit(50)->get(),
            'spool_lines' => is_file($spool) ? count(array_filter(file($spool))) : 0,
            'audit' => [
                'events' => AuditEvent::count(),
                'head' => $audit->head(),
                'first_broken_row' => $audit->verify(),
                'recent' => AuditEvent::orderByDesc('id')->limit(30)->get(),
            ],
        ]);
    }
}
