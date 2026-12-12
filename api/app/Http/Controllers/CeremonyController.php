<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCeremonyRequest;
use App\Http\Resources\DrawResource;
use App\Models\Ceremony;
use App\Models\Draw;
use App\Services\Ceremony\CeremonyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CeremonyController extends Controller
{
    public function store(StoreCeremonyRequest $request, CeremonyService $service): JsonResponse
    {
        $c = $service->create($request->validated(), $request->user());

        return response()->json($this->present($c), 201)->header('Location', url("/ceremonies/{$c->id}"));
    }

    /** Public: the big screen polls this every second. The secret appears only once the draw is stored. */
    public function show(Request $request, string $id, CeremonyService $service): JsonResponse
    {
        $c = $this->visible($request, $id);
        if ($c->windowExpired()) {
            $service->expireWindows();
            $c->refresh();
        }

        return response()->json($this->present($c, $request));
    }

    public function open(Request $request, string $id, CeremonyService $service): JsonResponse
    {
        abort_unless($request->user()?->canDraw(), 403);

        return response()->json($this->present($service->open($this->visible($request, $id), $request->user())));
    }

    public function trigger(Request $request, string $id, CeremonyService $service): JsonResponse
    {
        abort_unless($request->user()?->canDraw(), 403);
        $key = $request->header('Idempotency-Key');
        $draw = $service->trigger($this->visible($request, $id), $request->user(), $key);

        return (new DrawResource($draw))->response()->setStatusCode(201)->header('Location', url("/draws/{$draw->id}"));
    }

    public function reveal(Request $request, string $id, CeremonyService $service): JsonResponse
    {
        abort_unless($request->user()?->canDraw(), 403);
        $draw = $service->reveal($this->visible($request, $id), $request->user());

        return (new DrawResource($draw))->response()->setStatusCode(201);
    }

    private function visible(Request $request, string $id): Ceremony
    {
        $c = Ceremony::find(strtolower($id));
        abort_if(! $c || ($c->isTest() && ! $request->user('sanctum')?->canDraw()), 404, 'Ceremony not found.');

        return $c;
    }

    private function present(Ceremony $c, ?Request $request = null): array
    {
        // The draw (and the secret, from which anyone could recompute it) is public
        // only once the TD has confirmed it. Officials always see it.
        $draw = $c->draw_id ? Draw::find($c->draw_id) : null;
        $showDraw = $draw && ($draw->isPublic() || $request === null || $request->user('sanctum')?->canDraw());

        $fmt = fn ($t) => $t?->format('Y-m-d\TH:i:s.up');

        return [
            'id' => $c->id,
            'mode' => $c->mode,
            'status' => $c->status,
            'competition' => $c->competition,
            'start_list_hash' => $c->start_list_hash,
            'rule_set_hash' => $c->rule_set_hash,
            'rule_set' => $c->rule_set,
            'commitment' => $c->commitment,
            'athletes' => count($c->start_list),
            'window_minutes' => $c->window_minutes,
            'window_opens_at' => $fmt($c->window_opens_at),
            'window_closes_at' => $fmt($c->window_closes_at),
            'triggered_at' => $fmt($c->triggered_at),
            'drand_round' => $c->drand_round,
            'draw_id' => $showDraw ? $c->draw_id : null,
            'draw_acknowledged' => $draw?->acknowledged,
            'server_secret' => $showDraw ? $c->server_secret : null,
            'supersedes_draw_id' => $c->supersedes_draw_id,
            'server_time' => now()->format('Y-m-d\TH:i:s.up'),
        ];
    }
}
