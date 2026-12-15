<?php

namespace App\Http\Controllers;

use App\Domain\Access\UserCanDraw;
use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawStatus;
use App\Domain\Randomness\Dice;
use App\Http\ApiFormat;
use App\Http\Requests\StoreDiceDrawRequest;
use App\Http\Requests\StoreDrawRequest;
use App\Http\Requests\StoreManualDrawRequest;
use App\Http\Requests\SupersedeDrawRequest;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Repositories\DrawRepository;
use App\Services\DrawAcknowledger;
use App\Services\DrawConflict;
use App\Services\DrawService;
use App\Services\DrawVerifier;
use App\Services\ManualDrawService;
use App\Services\OfflineImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DrawController extends Controller
{
    private const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    private const IDEMPOTENCY_KEY_MAX = 100;

    /** The largest .fisdraw.json accepted, in KB: far above a full start list with its event log. */
    private const EXPORT_MAX_KB = 2048;

    private const MIN_REASON_LENGTH = SupersedeDrawRequest::MIN_REASON_LENGTH;

    public function __construct(private readonly DrawRepository $draws) {}

    public function index(Request $request): JsonResponse
    {
        $canSeeTests = (bool) $request->user('sanctum')?->canDraw();
        $draws = $this->draws->paginate(
            $request->only('mode', 'source', 'status', 'codex'),
            publicOnly: ! $canSeeTests,
            perPage: ApiFormat::perPage($request),
        );

        return response()->json([
            'data' => collect($draws->items())->map(fn (Draw $draw) => [
                'id' => $draw->id, 'mode' => $draw->mode, 'source' => $draw->source, 'status' => $draw->status,
                'acknowledged' => $draw->acknowledged,
                'verification' => $draw->verification, 'competition' => $draw->competition,
                'created_at' => ApiFormat::timestamp($draw->created_at),
                'drawn_at' => ApiFormat::timestamp($draw->drawn_at),
                'athletes' => $draw->results_count, 'supersedes_draw_id' => $draw->supersedes_draw_id,
            ]),
            'meta' => ApiFormat::pageMeta($draws),
        ]);
    }

    public function store(StoreDrawRequest $request, DrawService $service): JsonResponse
    {
        $draw = $service->create($request->validated(), $request->all(), $request->user(), $this->idempotencyKey($request));

        return $this->created($draw);
    }

    /** The beacon was unreachable: the same draw again, with dice rolled in front of the jury. */
    public function storeWithDice(StoreDiceDrawRequest $request, DrawService $service): JsonResponse
    {
        $fallback = $request->validated('dice_fallback');

        return $this->created($service->createWithDice(
            $request->safe()->except('dice_fallback'), $request->except('dice_fallback'), $request->user(),
            $fallback['failure_id'], new Dice($fallback['dice']), $fallback['witnesses'], $fallback['reason'],
        ));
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

    /** Redraw: a new draw with the corrected start list, linked to the old one by a public reason. */
    public function supersede(SupersedeDrawRequest $request, string $id, DrawService $draws): JsonResponse
    {
        $old = $this->visibleDraw($request, $id);
        if ($old->status !== DrawStatus::Completed) {
            throw new DrawConflict('Only a completed draw can be superseded.');
        }
        if ($old->isTest()) {
            throw new DrawConflict('Test draws are never superseded; run another test draw.');
        }
        // A redraw is always official; the competition is the old draw's unless the request corrects it.
        $input = ['mode' => DrawMode::Official->value] + $request->validated() + ['competition' => $old->competition];
        $supersede = ['draw_id' => $old->id, 'reason' => "[{$input['reason_code']}] {$input['reason']}"];

        return $this->created($draws->create($input, $request->all() + ['athletes' => $input['athletes']], $request->user(), $this->idempotencyKey($request), $supersede));
    }

    /** The TD confirms the draw reached their screen. Until then it is not public. */
    public function acknowledge(Request $request, string $id, DrawAcknowledger $acknowledger, UserCanDraw $userCanDraw): DrawResource
    {
        $userCanDraw();

        return new DrawResource($acknowledger->acknowledge($this->visibleDraw($request, $id), $request->user()));
    }

    public function importOffline(Request $request, OfflineImportService $service, UserCanDraw $userCanDraw): JsonResponse
    {
        $userCanDraw();

        // Only what the offline app produces: its .fisdraw.json file, and a scan of the signed protocol.
        $request->validate([
            'export' => ['sometimes', 'file', 'extensions:json', 'mimetypes:application/json,text/plain', 'max:'.self::EXPORT_MAX_KB],
            'protocol' => StoreManualDrawRequest::PROTOCOL_RULES,
        ]);
        $export = $request->hasFile('export')
            ? json_decode($request->file('export')->get(), true)
            : $request->json()->all();
        abort_unless(is_array($export), Response::HTTP_UNPROCESSABLE_ENTITY, 'The export file is not valid JSON.');
        $protocol = $request->hasFile('protocol') ? $request->file('protocol')->store('protocols') : null;

        // Only to replace the competition's official online draw, confirmed or not; admin only.
        $override = $request->query('supersede_reason') ?? $request->input('supersede_reason');
        abort_if($override !== null && mb_strlen(trim((string) $override)) < self::MIN_REASON_LENGTH, Response::HTTP_UNPROCESSABLE_ENTITY,
            'supersede_reason needs at least '.self::MIN_REASON_LENGTH.' characters.');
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
        $draw = $this->draws->find($id);
        // Test draws and draws the TD has not confirmed yet are not public:
        // other callers get the same 404 as an unknown ID.
        abort_if(! $draw || (! $draw->isPublic() && ! $request->user('sanctum')?->canDraw()), Response::HTTP_NOT_FOUND, 'Draw not found.');

        return $draw;
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = $request->header(self::IDEMPOTENCY_HEADER);
        abort_if($key !== null && ! preg_match('/^[\x21-\x7E]{1,'.self::IDEMPOTENCY_KEY_MAX.'}$/', $key), Response::HTTP_UNPROCESSABLE_ENTITY,
            self::IDEMPOTENCY_HEADER.' must be 1-'.self::IDEMPOTENCY_KEY_MAX.' visible ASCII characters.');

        return $key;
    }

    private function created(Draw $draw): JsonResponse
    {
        $replayed = (bool) $draw->getAttribute('replayed');

        return (new DrawResource($draw))->response()
            ->setStatusCode($replayed ? Response::HTTP_OK : Response::HTTP_CREATED)
            ->header('Location', url("/draws/{$draw->id}"))
            ->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
    }
}
