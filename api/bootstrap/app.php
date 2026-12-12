<?php

use App\Domain\Drand\DrandUnavailable;
use App\Domain\Draw\DrawInputException;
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
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);

        $exceptions->render(fn (DrawInputException $e) => response()->json([
            'message' => $e->getMessage(),
            'errors' => $e->errors,
        ], 422));

        $exceptions->render(fn (IdempotencyConflict $e) => response()->json(['message' => $e->getMessage()], 409));

        $exceptions->render(fn (DrandUnavailable $e) => response()->json([
            'message' => 'The public randomness beacon (drand) is not reachable, so no draw was made. Retry, or use the offline backup.',
        ], 503));
    })->create();
