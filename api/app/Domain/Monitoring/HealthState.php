<?php

namespace App\Domain\Monitoring;

use App\Domain\Concerns\HasValues;

/** The state of a monitor or a readiness check. */
enum HealthState: string
{
    use HasValues;

    case Ok = 'ok';
    case Failing = 'failing';

    public static function of(bool $healthy): self
    {
        return $healthy ? self::Ok : self::Failing;
    }
}
