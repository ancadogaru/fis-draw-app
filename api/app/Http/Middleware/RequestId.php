<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** A request ID on every log line, audit event and failure record, and in the response. */
class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', (string) $request->header('X-Request-Id'))
            ? $request->header('X-Request-Id')
            : (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
