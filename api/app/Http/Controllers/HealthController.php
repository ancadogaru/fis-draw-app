<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\HealthState;
use App\Services\Monitoring\ReadinessService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class HealthController extends Controller
{
    /** The PHP process answers. */
    public function live(): JsonResponse
    {
        return response()->json(['status' => HealthState::Ok]);
    }

    /** Everything a draw needs is reachable. Used by the deploy health check and the external uptime monitor. */
    public function ready(ReadinessService $readiness): JsonResponse
    {
        $result = $readiness->check();

        $healthy = $result['healthy'];
        $status = $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE;

        return response()->json(['status' => HealthState::of($healthy), 'checks' => $result['checks']], $status);
    }
}
