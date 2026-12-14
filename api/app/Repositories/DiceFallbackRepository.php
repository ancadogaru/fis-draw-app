<?php

namespace App\Repositories;

use App\Models\DiceFallback;

/** Failed draws that can still be made with witnessed dice after a beacon failure. */
interface DiceFallbackRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): DiceFallback;

    public function find(string $failureId): ?DiceFallback;

    /** Links the fallback to the draw it produced. False when it was already used: a fallback draws once. */
    public function markUsed(string $failureId, string $drawId): bool;
}
