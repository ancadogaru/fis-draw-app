<?php

namespace App\Repositories\Eloquent;

use App\Models\Athlete;
use App\Repositories\AthleteRepository;
use Illuminate\Support\Collection;

class EloquentAthleteRepository implements AthleteRepository
{
    public function search(array $filters, int $limit): Collection
    {
        return Athlete::with('seedings')
            ->when($filters['sector'] ?? null, fn ($q, $v) => $q->where('sector', $v))
            ->when($filters['gender'] ?? null, fn ($q, $v) => $q->where('gender', $v))
            ->limit($limit)
            ->get();
    }

    /** @param  array<string, mixed>  $attributes */
    public function saveByFisCode(string $fisCode, array $attributes): Athlete
    {
        return Athlete::updateOrCreate(['fis_code' => $fisCode], $attributes);
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $values
     */
    public function saveSeeding(Athlete $athlete, array $key, array $values): void
    {
        $athlete->seedings()->updateOrCreate($key, $values);
    }
}
