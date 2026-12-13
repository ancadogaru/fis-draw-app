<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** What an audit event is about. */
enum AuditSubject: string
{
    use HasValues;

    case Draw = 'draw';
    case User = 'user';
    case RuleSet = 'rule_set';
}
