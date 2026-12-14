<?php

namespace App\Repositories;

use App\Models\DrawFailure;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface DrawFailureRepository
{
    /** @param  array<string, mixed>  $row */
    public function create(array $row): void;

    /**
     * Used when replaying the spool: a row already stored is left as it is.
     *
     * @param  array<string, mixed>  $row
     */
    public function createIfMissing(array $row): void;

    public function countOfficialSince(CarbonInterface $since): int;

    /** @return Collection<int, DrawFailure> */
    public function latest(int $limit): Collection;
}
