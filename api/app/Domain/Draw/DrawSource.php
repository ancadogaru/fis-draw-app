<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** How the draw was made. */
enum DrawSource: string
{
    use HasValues;

    case Automatic = 'automatic';
    case Manual = 'manual';
    case Offline = 'offline';
}
