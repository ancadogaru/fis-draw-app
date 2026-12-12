<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDrawRequest;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Services\DrawService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DrawController extends Controller
{
    public function store(StoreDrawRequest $request, DrawService $service): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[\x21-\x7E]{1,100}$/', $key), 422, 'Idempotency-Key must be 1-100 visible ASCII characters.');

        $draw = $service->create($request->validated(), $request->all(), $request->user(), $key);
        $replayed = (bool) $draw->getAttribute('replayed');

        return (new DrawResource($draw))->response()
            ->setStatusCode($replayed ? 200 : 201)
            ->header('Location', url("/draws/{$draw->id}"))
            ->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
    }

    public function show(Request $request, string $id): DrawResource
    {
        $draw = Draw::with('results', 'creator')->find($id);

        // Test draws are never public: anonymous callers get the same 404 as an unknown ID.
        $user = $request->user('sanctum');
        abort_if(! $draw || ($draw->isTest() && ! $user?->canDraw()), 404, 'Draw not found.');

        return new DrawResource($draw);
    }
}
