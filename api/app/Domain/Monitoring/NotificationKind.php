<?php

namespace App\Domain\Monitoring;

use App\Domain\Concerns\HasValues;

/** Which moment of an incident a notification reports. */
enum NotificationKind: string
{
    use HasValues;

    case Opened = 'opened';
    case Resolved = 'resolved';
    case Reminder = 'reminder';

    /** The word in the alert's subject line. */
    public function headline(): string
    {
        return match ($this) {
            self::Opened => 'DOWN',
            self::Resolved => 'RESOLVED',
            self::Reminder => 'STILL DOWN',
        };
    }
}
