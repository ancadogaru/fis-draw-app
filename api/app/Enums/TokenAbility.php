<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Sanctum token abilities. */
enum TokenAbility: string
{
    use HasValues;

    case DrawsCreate = 'draws:create';
    case DrawsReadTest = 'draws:read-test';
    case DrawsRead = 'draws:read';
}
