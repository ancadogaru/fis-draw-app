<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** Where a draw attempt failed before a row was committed. */
enum FailureStage: string
{
    use HasValues;

    case Randomness = 'randomness';
    case Persist = 'persist';
}
