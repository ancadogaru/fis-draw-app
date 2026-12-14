<?php

use App\Domain\Draw\DrawInputException;
use App\Domain\Randomness\BeaconUnavailable;
use App\Http\Middleware\RequestId;
use App\Services\DrawConflict;
use App\Services\Failures\DrawFailed;
use App\Services\IdempotencyConflict;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RequestId::class);
        // There is no login page to redirect to: a request without a token gets 401 JSON,
        // whatever its Accept header (without this, a plain curl got a 500).
        $middleware->redirectGuestsTo(fn () => null);
        // Bearer tokens only, no cookie sessions: no statefulApi(), so a browser
        // calling from the same origin (Swagger UI, the Vue app) needs no CSRF token.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);

        $exceptions->render(fn (DrawInputException $e) => response()->json([
            'message' => $e->getMessage(),
            'errors' => $e->errors,
        ], 422));

        $exceptions->render(fn (IdempotencyConflict $e) => response()->json(['message' => $e->getMessage()], 409));

        $exceptions->render(fn (DrawConflict $e) => response()->json(['message' => $e->getMessage()], 409));

        $exceptions->render(fn (DrawFailed $e) => response()->json([
            'message' => $e->getMessage(),
            'failure_id' => $e->failureId,
        ] + $e->extra, 503));

        $exceptions->render(fn (BeaconUnavailable $e) => response()->json([
            'message' => 'The public randomness beacon is not reachable, so no draw was made. Retry, or use the offline backup.',
        ], 503));
    })->create();
