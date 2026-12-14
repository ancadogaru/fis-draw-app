<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** Why an official draw is redrawn. */
enum SupersedeReason: string
{
    use HasValues;

    case FactualError = 'factual_error';
    case Postponement = 'postponement';
}
