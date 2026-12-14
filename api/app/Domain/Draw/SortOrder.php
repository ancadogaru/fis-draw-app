<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** Which end of a seeding value is better. */
enum SortOrder: string
{
    use HasValues;

    case Asc = 'asc';
    case Desc = 'desc';
}
