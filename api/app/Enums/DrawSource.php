<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** How the draw was made. */
enum DrawSource: string
{
    use HasValues;

    case Automatic = 'automatic';
    case Manual = 'manual';
    case Offline = 'offline';
}
