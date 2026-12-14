<?php

namespace App\Repositories\Eloquent;

use App\Domain\Draw\DrawMode;
use App\Models\DrawFailure;
use App\Repositories\DrawFailureRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class EloquentDrawFailureRepository implements DrawFailureRepository
{
    public function create(array $row): void
    {
        DrawFailure::create($row);
    }

    public function createIfMissing(array $row): void
    {
        DrawFailure::firstOrCreate(['id' => $row['id']], $row);
    }

    public function countOfficialSince(CarbonInterface $since): int
    {
        return DrawFailure::where('mode', DrawMode::Official)->where('occurred_at', '>=', $since)->count();
    }

    public function latest(int $limit): Collection
    {
        return DrawFailure::orderByDesc('occurred_at')->limit($limit)->get();
    }
}
