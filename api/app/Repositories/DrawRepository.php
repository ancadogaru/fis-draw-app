<?php

namespace App\Repositories;

use App\Models\Draw;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface DrawRepository
{
    /** A draw with its results, creator and successor; null when unknown. */
    public function find(string $id): ?Draw;

    /** Locks the row until the surrounding transaction ends. */
    public function findForUpdate(string $id): Draw;

    /**
     * Several draws at once, without their results.
     *
     * @param  list<string>  $ids
     * @return Collection<string, Draw> keyed by id; unknown ids are left out
     */
    public function findMany(array $ids): Collection;

    public function isAcknowledged(string $id): bool;

    /** The id of the draw that superseded this one, if any. */
    public function supersededBy(string $id): ?string;

    public function findByIdempotencyKey(int $userId, string $key): ?Draw;

    /**
     * The completed official draw of this competition (FIS codex, and race date when given)
     * in the FIS season (1 July to 30 June) that contains $moment.
     *
     * @param  array<string, mixed>  $competition
     */
    public function officialDrawFor(array $competition, CarbonInterface $moment): ?Draw;

    /**
     * @param  array{mode?: string, source?: string, status?: string, codex?: string}  $filters
     * @param  bool  $publicOnly  only confirmed (or superseded) official draws
     * @return LengthAwarePaginator<int, Draw>
     */
    public function paginate(array $filters, bool $publicOnly, int $perPage): LengthAwarePaginator;

    /**
     * Stores a draw and its result rows. Call inside Database::transaction.
     *
     * @param  list<array<string, mixed>>  $results
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, array $results): Draw;

    /** The two one-way changes the immutability trigger allows. */
    public function markSuperseded(string $id): void;

    public function markAcknowledged(string $id): void;
}
