<?php

namespace App\Services;

use App\Http\ApiFormat;
use App\Models\Draw;
use App\Repositories\DrawRepository;
use Symfony\Component\HttpFoundation\Response;

/** Read side of draws: the public list, shaped for the API. */
class DrawOverviewService
{
    public function __construct(private readonly DrawRepository $draws) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: mixed, meta: mixed}
     */
    public function list(array $filters, bool $canSeeTests, int $perPage): array
    {
        $draws = $this->draws->paginate($filters, publicOnly: ! $canSeeTests, perPage: $perPage);

        return [
            'data' => collect($draws->items())->map(fn (Draw $draw) => $this->row($draw)),
            'meta' => ApiFormat::pageMeta($draws),
        ];
    }

    /**
     * A draw anyone may see. Test draws and draws the TD has not confirmed yet are not public:
     * other callers get the same 404 as an unknown ID.
     */
    public function visible(string $id, bool $canSeeTests): Draw
    {
        $draw = $this->draws->find($id);
        abort_if(! $draw || (! $draw->isPublic() && ! $canSeeTests), Response::HTTP_NOT_FOUND, 'Draw not found.');

        return $draw;
    }

    /** @return array<string, mixed> */
    private function row(Draw $draw): array
    {
        return [
            'id' => $draw->id,
            'mode' => $draw->mode,
            'source' => $draw->source,
            'status' => $draw->status,
            'acknowledged' => $draw->acknowledged,
            'verification' => $draw->verification,
            'competition' => $draw->competition,
            'created_at' => ApiFormat::timestamp($draw->created_at),
            'drawn_at' => ApiFormat::timestamp($draw->drawn_at),
            'athletes' => $draw->results_count,
            'supersedes_draw_id' => $draw->supersedes_draw_id,
        ];
    }
}
