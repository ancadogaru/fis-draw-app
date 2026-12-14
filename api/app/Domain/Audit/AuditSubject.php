<?php

namespace App\Domain\Audit;

use App\Domain\Concerns\HasValues;

/** What an audit event is about. */
enum AuditSubject: string
{
    use HasValues;

    case Draw = 'draw';
    case User = 'user';
    case RuleSet = 'rule_set';
}
