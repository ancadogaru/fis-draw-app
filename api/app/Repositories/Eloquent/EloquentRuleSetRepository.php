<?php

namespace App\Repositories\Eloquent;

use App\Models\RuleSetVersion;
use App\Repositories\RuleSetRepository;
use Illuminate\Support\Collection;

class EloquentRuleSetRepository implements RuleSetRepository
{
    public function find(int $id): ?RuleSetVersion
    {
        return RuleSetVersion::find($id);
    }

    public function findMany(array $ids): Collection
    {
        return RuleSetVersion::whereKey($ids)->get()->keyBy('id');
    }

    public function latestVersionForUpdate(string $key): ?RuleSetVersion
    {
        return RuleSetVersion::where('key', $key)->orderByDesc('version')->lockForUpdate()->first();
    }

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): RuleSetVersion
    {
        return RuleSetVersion::create($attributes);
    }

    public function all(): Collection
    {
        return RuleSetVersion::orderBy('key')->orderByDesc('version')->get();
    }
}
