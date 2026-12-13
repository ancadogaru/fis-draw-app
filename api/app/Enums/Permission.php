<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** The gates routes are guarded by (defined in AppServiceProvider). */
enum Permission: string
{
    use HasValues;

    case Draw = 'draw';
    case Administer = 'administer';
}
