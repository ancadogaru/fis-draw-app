<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** How an alert reaches a recipient. */
enum AlertChannel: string
{
    use HasValues;

    case Email = 'email';
    case Sms = 'sms';
}
