<?php

namespace App\Domain\Audit;

use App\Domain\Concerns\HasValues;

/** Every action the audit trail records. The value is what the hash chain stores. */
enum AuditAction: string
{
    use HasValues;

    case DrawCreated = 'draw.created';
    case DrawCreatedWithDice = 'draw.created_with_dice';
    case DrawSuperseded = 'draw.superseded';
    case DrawAcknowledged = 'draw.acknowledged';
    case DrawManualRecorded = 'draw.manual_recorded';
    case DrawOfflineImported = 'draw.offline_imported';
    case RuleSetPublished = 'rule_set.published';
    case AuthTokenCreated = 'auth.token_created';
}
