<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Why an official draw is redrawn. */
enum SupersedeReason: string
{
    use HasValues;

    case FactualError = 'factual_error';
    case Postponement = 'postponement';
}
