<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** How the athletes inside one group are ordered. */
enum GroupOrder: string
{
    use HasValues;

    case Random = 'random';
    case BySeeding = 'by_seeding';
    case ReverseSeeding = 'reverse_seeding';
}
