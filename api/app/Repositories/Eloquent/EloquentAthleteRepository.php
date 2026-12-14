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
            ->when($filters['sector'] ?? null, fn ($query, $value) => $query->where('sector', $value))
            ->when($filters['gender'] ?? null, fn ($query, $value) => $query->where('gender', $value))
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
