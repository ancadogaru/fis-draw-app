<?php

namespace App\Services\Failures;

/**
 * Where a failure is written when the database itself is down: one JSON line per
 * failure, on a mounted volume. The recorder replays it; the health checks and the
 * operations overview report what is waiting in it.
 */
final class FailureSpool
{
    public static function path(): string
    {
        return storage_path('spool/failures.jsonl');
    }
}
