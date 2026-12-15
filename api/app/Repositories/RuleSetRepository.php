<?php

namespace App\Repositories;

use App\Models\RuleSetVersion;
use Illuminate\Support\Collection;

interface RuleSetRepository
{
    public function find(int $id): ?RuleSetVersion;

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, RuleSetVersion> keyed by id; unknown ids are left out
     */
    public function findMany(array $ids): Collection;

    /** The newest version of a key, locked until the transaction ends. */
    public function latestVersionForUpdate(string $key): ?RuleSetVersion;

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): RuleSetVersion;

    /** @return Collection<int, RuleSetVersion> by key, newest version first */
    public function all(): Collection;
}
