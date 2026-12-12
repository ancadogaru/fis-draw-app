<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Second lock on immutability (the first: there are no update or delete routes;
 * the third: database triggers). Models using this refuse updates and deletes,
 * except an explicit status transition allowed by the model.
 */
trait Immutable
{
    public static function bootImmutable(): void
    {
        static::updating(function ($model) {
            if (! $model->allowsUpdate()) {
                throw new LogicException(static::class.' is immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException(static::class.' is immutable.'));
    }

    protected function allowsUpdate(): bool
    {
        return false;
    }
}
