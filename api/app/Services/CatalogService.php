<?php

namespace App\Services;

use App\Domain\Draw\SeedingType;
use App\Domain\Draw\StartList;
use App\Models\Athlete;
use App\Models\RuleSetVersion;
use App\Repositories\AthleteRepository;
use App\Repositories\RuleSetRepository;
use Illuminate\Support\Collection;

/** Read side of the reference data a draw is built from: athletes, seeding types, rule sets. */
class CatalogService
{
    public function __construct(
        private readonly AthleteRepository $athletes,
        private readonly RuleSetRepository $ruleSets,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, non-empty-array<string, float|int|string|null>>
     */
    public function athletes(array $filters, ?string $discipline): Collection
    {
        return $this->athletes->search($filters, StartList::MAX_ATHLETES)
            ->map(fn (Athlete $athlete): array => $athlete->only('fis_code', 'name', 'birth_year', 'nation', 'gender', 'sector') + $athlete->currentSeeding($discipline))
            ->sortBy(fn ($athlete) => [isset($athlete['fis_points']) ? 0 : 1, $athlete['fis_points'] ?? 0])
            ->values();
    }

    /**
     * The seeding types the API accepts, from App\Domain\Draw\SeedingType.
     *
     * @return list<array<string, mixed>>
     */
    public function seedingTypes(): array
    {
        return array_map(fn (SeedingType $type) => [
            'key' => $type->value,
            'label' => $type->label(),
            'default_order' => $type->defaultOrder()->value,
            'integer' => $type->isInteger(),
        ], SeedingType::cases());
    }

    /** @return Collection<int, RuleSetVersion> */
    public function ruleSets(): Collection
    {
        return $this->ruleSets->all();
    }
}
