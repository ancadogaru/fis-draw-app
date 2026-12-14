<?php

namespace App\Repositories;

use App\Models\Athlete;
use Illuminate\Support\Collection;

interface AthleteRepository
{
    /**
     * @param  array{sector?: string, gender?: string}  $filters
     * @return Collection<int, Athlete> with their seedings
     */
    public function search(array $filters, int $limit): Collection;

    /**
     * Creates or updates the athlete with this FIS code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function saveByFisCode(string $fisCode, array $attributes): Athlete;

    /**
     * Creates or updates one seeding value (type, discipline, list) of the athlete.
     *
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $values
     */
    public function saveSeeding(Athlete $athlete, array $key, array $values): void;
}
