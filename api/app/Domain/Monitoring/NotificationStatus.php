<?php

namespace App\Domain\Monitoring;

use App\Domain\Concerns\HasValues;

/** An alert notification's way through the sender. */
enum NotificationStatus: string
{
    use HasValues;

    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
