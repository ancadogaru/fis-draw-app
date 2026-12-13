<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Where a draw attempt failed before a row was committed. */
enum FailureStage: string
{
    use HasValues;

    case Randomness = 'randomness';
    case Persist = 'persist';
}
