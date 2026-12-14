<?php

namespace App\Domain\Access;

use App\Domain\Concerns\HasValues;

/** Sanctum token abilities. */
enum TokenAbility: string
{
    use HasValues;

    case DrawsCreate = 'draws:create';
    case DrawsReadTest = 'draws:read-test';
    case DrawsRead = 'draws:read';
}
