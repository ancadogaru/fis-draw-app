<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** A draw is written once as completed; the only change allowed is to superseded. */
enum DrawStatus: string
{
    use HasValues;

    case Completed = 'completed';
    case Superseded = 'superseded';
}
