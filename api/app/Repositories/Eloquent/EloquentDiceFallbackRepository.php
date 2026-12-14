<?php

namespace App\Repositories\Eloquent;

use App\Models\DiceFallback;
use App\Repositories\DiceFallbackRepository;

class EloquentDiceFallbackRepository implements DiceFallbackRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): DiceFallback
    {
        return DiceFallback::create($attributes);
    }

    public function find(string $failureId): ?DiceFallback
    {
        return DiceFallback::find(strtolower($failureId));
    }

    public function markUsed(string $failureId, string $drawId): bool
    {
        return DiceFallback::whereKey($failureId)->whereNull('draw_id')->update(['draw_id' => $drawId]) === 1;
    }
}
