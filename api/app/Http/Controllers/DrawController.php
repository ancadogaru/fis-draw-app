<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDrawRequest;
use App\Http\Requests\StoreManualDrawRequest;
use App\Http\Requests\SupersedeDrawRequest;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Services\Ceremony\CeremonyService;
use App\Services\DrawAcknowledger;
use App\Services\DrawConflict;
use App\Services\DrawService;
use App\Services\DrawVerifier;
use App\Services\ManualDrawService;
use App\Services\OfflineImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DrawController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $canSeeTests = (bool) $request->user('sanctum')?->canDraw();
        $draws = Draw::query()
            ->when(! $canSeeTests, fn ($q) => $q->where('mode', 'official')
                ->where(fn ($q) => $q->where('acknowledged', true)->orWhere('status', 'superseded')))
            ->when($request->query('mode'), fn ($q, $v) => $q->where('mode', $v))
            ->when($request->query('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('codex'), fn ($q, $v) => $q->where('competition->codex', $v))
            ->withCount('results')
            ->orderByDesc('created_at')
            ->paginate(min(100, (int) $request->query('per_page', 25)));

        return response()->json([
            'data' => $draws->map(fn (Draw $d) => [
                'id' => $d->id, 'mode' => $d->mode, 'source' => $d->source, 'status' => $d->status,
                'acknowledged' => $d->acknowledged,
                'verification' => $d->verification, 'competition' => $d->competition,
                'created_at' => $d->created_at->format('Y-m-d\TH:i:s.up'),
                'drawn_at' => $d->drawn_at?->format('Y-m-d\TH:i:s.up'),
                'athletes' => $d->results_count, 'supersedes_draw_id' => $d->supersedes_draw_id,
            ]),
            'meta' => ['page' => $draws->currentPage(), 'last_page' => $draws->lastPage(), 'total' => $draws->total()],
        ]);
    }

    public function store(StoreDrawRequest $request, DrawService $service): JsonResponse
    {
        $draw = $service->create($request->validated(), $request->all(), $request->user(), $this->idempotencyKey($request));

        return $this->created($draw);
    }

    public function show(Request $request, string $id): DrawResource
    {
        return new DrawResource($this->visibleDraw($request, $id));
    }

    public function verify(Request $request, string $id, DrawVerifier $verifier): JsonResponse
    {
        $draw = $this->visibleDraw($request, $id);

        return response()->json(['id' => $draw->id] + $verifier->verify($draw));
    }

    /** Redraw: one-shot by default, or a new ceremony (new commitment and window) with "ceremony": true. */
    public function supersede(SupersedeDrawRequest $request, string $id, DrawService $draws, CeremonyService $ceremonies): JsonResponse
    {
        $old = Draw::findOrFail($id);
        if ($old->status !== 'completed') {
            throw new DrawConflict('Only a completed draw can be superseded.');
        }
        if ($old->isTest()) {
            throw new DrawConflict('Test draws are never superseded; run another test draw.');
        }
        $input = $request->validated() + ['mode' => 'official', 'competition' => $old->competition];
        $input['mode'] = 'official';
        $supersede = ['draw_id' => $old->id, 'reason' => "[{$input['reason_code']}] {$input['reason']}"];

        if ($request->boolean('ceremony')) {
            $ceremony = $ceremonies->create($input, $request->user(), $supersede);

            return response()->json(['ceremony_id' => $ceremony->id, 'commitment' => $ceremony->commitment], 201);
        }

        return $this->created($draws->create($input, $request->all() + ['athletes' => $input['athletes']], $request->user(), $this->idempotencyKey($request), $supersede));
    }

    /** The TD confirms the draw reached their screen. Until then it is not public. */
    public function acknowledge(Request $request, string $id, DrawAcknowledger $acknowledger): DrawResource
    {
        abort_unless($request->user()?->canDraw(), 403);

        return new DrawResource($acknowledger->acknowledge($this->visibleDraw($request, $id), $request->user()));
    }

    public function importOffline(Request $request, OfflineImportService $service): JsonResponse
    {
        abort_unless($request->user()?->canDraw(), 403);
        $export = $request->hasFile('export')
            ? json_decode($request->file('export')->get(), true)
            : $request->json()->all();
        abort_unless(is_array($export), 422, 'The export file is not valid JSON.');
        $protocol = $request->hasFile('protocol') ? $request->file('protocol')->store('protocols') : null;

        // Only to replace an online draw the TD had already confirmed; admin only.
        $override = $request->query('supersede_reason') ?? $request->input('supersede_reason');
        abort_if($override !== null && mb_strlen(trim((string) $override)) < 10, 422, 'supersede_reason needs at least 10 characters.');
        unset($export['supersede_reason']);

        return $this->created($service->import($export, $request->user(), $protocol, $override));
    }

    public function storeManual(StoreManualDrawRequest $request, ManualDrawService $service): JsonResponse
    {
        $protocol = $request->hasFile('protocol') ? $request->file('protocol')->store('protocols') : null;

        return $this->created($service->record($request->safe()->except('protocol'), $request->except('protocol'), $request->user(), $protocol));
    }

    private function visibleDraw(Request $request, string $id): Draw
    {
        $draw = Draw::with('results', 'creator', 'supersededBy')->find(strtolower($id));
        // Test draws and draws the TD has not confirmed yet are not public:
        // other callers get the same 404 as an unknown ID.
        abort_if(! $draw || (! $draw->isPublic() && ! $request->user('sanctum')?->canDraw()), 404, 'Draw not found.');

        return $draw;
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[\x21-\x7E]{1,100}$/', $key), 422, 'Idempotency-Key must be 1-100 visible ASCII characters.');

        return $key;
    }

    private function created(Draw $draw): JsonResponse
    {
        $replayed = (bool) $draw->getAttribute('replayed');

        return (new DrawResource($draw))->response()
            ->setStatusCode($replayed ? 200 : 201)
            ->header('Location', url("/draws/{$draw->id}"))
            ->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
    }
}
