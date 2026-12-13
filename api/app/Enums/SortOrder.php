<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Which end of a seeding value is better. */
enum SortOrder: string
{
    use HasValues;

    case Asc = 'asc';
    case Desc = 'desc';
}
