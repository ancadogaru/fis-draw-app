<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use App\Repositories\Database;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class HealthController extends Controller
{
    private const STORAGE = 'storage';

    /** The PHP process answers. */
    public function live(): JsonResponse
    {
        return response()->json(['status' => HealthState::Ok]);
    }

    /** Everything a draw needs is reachable. Used by the load balancer and the external uptime monitor. */
    public function ready(Database $database): JsonResponse
    {
        $checks = [];
        try {
            $database->ping();
            $checks[MonitorKey::Database->value] = HealthState::Ok;
        } catch (Throwable) {
            $checks[MonitorKey::Database->value] = HealthState::Failing;
        }
        $checks[self::STORAGE] = HealthState::of(is_writable(storage_path('app')));

        $healthy = ! in_array(HealthState::Failing, $checks, true);

        return response()->json(['status' => HealthState::of($healthy), 'checks' => $checks], $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
