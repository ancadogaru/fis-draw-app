<?php

namespace App\Domain\Monitoring;

use App\Domain\Concerns\HasValues;
use App\Services\Monitoring\HealthChecks;

/** The in-app health checks; each one is a row in the monitors table. */
enum MonitorKey: string
{
    use HasValues;

    case Database = 'database';
    case Beacon = 'beacon';
    case DrawFailures = 'draw_failures';
    case AuditChain = 'audit_chain';
    case Spool = 'spool';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'Database reachable',
            self::Beacon => 'Randomness beacon reachable',
            self::DrawFailures => 'No failed official draws in the last '.HealthChecks::FAILURE_WINDOW_MINUTES.' minutes',
            self::AuditChain => 'Audit chain intact',
            self::Spool => 'Failure spool empty',
        };
    }

    public function severity(): Severity
    {
        return match ($this) {
            self::Beacon, self::Spool => Severity::Warning,
            default => Severity::Critical,
        };
    }

    /** Consecutive failed checks before an incident opens: one for what must never happen. */
    public function failureThreshold(): int
    {
        return match ($this) {
            self::DrawFailures, self::AuditChain => 1,
            default => 2,
        };
    }
}
