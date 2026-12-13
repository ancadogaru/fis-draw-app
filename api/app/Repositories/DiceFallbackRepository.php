<?php

namespace App\Repositories;

use App\Models\DiceFallback;

/** The secrets kept for drawing with dice after a beacon failure. */
interface DiceFallbackRepository
{
    public function create(array $attributes): DiceFallback;

    public function find(string $failureId): ?DiceFallback;

    /** Links the fallback to the draw it produced. False when it was already used: a fallback draws once. */
    public function markUsed(string $failureId, string $drawId): bool;
}
