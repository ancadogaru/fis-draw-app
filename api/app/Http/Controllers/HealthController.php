<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /** The PHP process answers. */
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    /** Everything a draw needs is reachable. Used by the load balancer and the external uptime monitor. */
    public function ready(): JsonResponse
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks['database'] = 'ok';
        } catch (Throwable) {
            $checks['database'] = 'failing';
        }
        $checks['storage'] = is_writable(storage_path('app')) ? 'ok' : 'failing';

        $ok = ! in_array('failing', $checks, true);

        return response()->json(['status' => $ok ? 'ok' : 'failing', 'checks' => $checks], $ok ? 200 : 503);
    }
}
