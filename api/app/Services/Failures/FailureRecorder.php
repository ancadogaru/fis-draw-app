<?php

namespace App\Services\Failures;

use App\Domain\Draw\FailureStage;
use Throwable;

/**
 * Records every draw attempt that did not reach a committed row, so that nothing
 * about a failed draw lives only in memory. SpoolingFailureRecorder is the
 * implementation in use.
 */
interface FailureRecorder
{
    /**
     * Records the failure and returns its id.
     *
     * @param  array<string, mixed>  $context  mode, user_id, payload_hash
     */
    public function record(FailureStage $stage, Throwable $exception, array $context = []): string;

    /** Moves failures that could not be stored at the time into storage. Returns the number moved. */
    public function replaySpool(): int;
}
