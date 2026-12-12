<?php

namespace App\Services\Failures;

use RuntimeException;
use Throwable;

/** A draw attempt failed after validation; the failure is on record under $failureId. Maps to 503. */
final class DrawFailed extends RuntimeException
{
    public function __construct(public readonly string $failureId, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
