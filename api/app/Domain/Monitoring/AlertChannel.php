<?php

namespace App\Domain\Monitoring;

use App\Domain\Concerns\HasValues;

/** How an alert reaches a recipient. */
enum AlertChannel: string
{
    use HasValues;

    case Email = 'email';
    case Sms = 'sms';
}
