<?php

namespace App\Services\Monitoring;

use App\Domain\Monitoring\MonitorKey;
use App\Domain\Randomness\RandomnessBeacon;
use App\Repositories\Database;
use App\Repositories\DrawFailureRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Failures\FailureRecorder;
use RuntimeException;

/** The in-app checks: what only the application itself can know. Each throws on failure. */
class HealthChecks
{
    /** A failed official draw in this window fails the draw_failures check. */
    public const FAILURE_WINDOW_MINUTES = 10;

    public function __construct(
        private readonly RandomnessBeacon $beacon,
        private readonly AuditLogger $audit,
        private readonly Database $database,
        private readonly DrawFailureRepository $failures,
    ) {}

    public function run(MonitorKey $key): void
    {
        match ($key) {
            MonitorKey::Database => $this->database->ping(),
            MonitorKey::Beacon => $this->beacon->latest(),
            MonitorKey::DrawFailures => $this->drawFailures(),
            MonitorKey::AuditChain => $this->auditChain(),
            MonitorKey::Spool => $this->spool(),
        };
    }

    private function drawFailures(): void
    {
        $failureCount = $this->failures->countOfficialSince(now()->subMinutes(self::FAILURE_WINDOW_MINUTES));
        if ($failureCount > 0) {
            throw new RuntimeException("$failureCount official draw attempt(s) failed in the last ".self::FAILURE_WINDOW_MINUTES.' minutes.');
        }
    }

    private function auditChain(): void
    {
        if (($broken = $this->audit->verify()) !== null) {
            throw new RuntimeException("Audit chain broken at row $broken.");
        }
    }

    private function spool(): void
    {
        $path = FailureRecorder::spoolPath();
        if (is_file($path) && filesize($path) > 0) {
            throw new RuntimeException('The failure spool holds records that are not in the database yet.');
        }
    }
}
