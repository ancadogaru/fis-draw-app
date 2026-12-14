<?php

namespace App\Domain\Access;

use App\Domain\Concerns\HasValues;

/** The gates routes are guarded by (defined in AppServiceProvider). */
enum Permission: string
{
    use HasValues;

    case Draw = 'draw';
    case Administer = 'administer';
}
