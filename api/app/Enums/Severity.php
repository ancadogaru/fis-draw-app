<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** How urgent an incident is. */
enum Severity: string
{
    use HasValues;

    case Critical = 'critical';
    case Warning = 'warning';

    /** A recipient whose threshold is $this gets incidents of $incident severity. */
    public function includes(self $incident): bool
    {
        return $this === self::Warning || $incident === self::Critical;
    }
}
