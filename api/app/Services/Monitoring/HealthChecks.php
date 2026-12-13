<?php

namespace App\Services\Monitoring;

use App\Domain\Randomness\RandomnessBeacon;
use App\Repositories\Database;
use App\Repositories\DrawFailureRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Failures\FailureRecorder;
use RuntimeException;

/** The in-app checks: what only the application itself can know. Each throws on failure. */
class HealthChecks
{
    public function __construct(
        private readonly RandomnessBeacon $beacon,
        private readonly AuditLogger $audit,
        private readonly Database $db,
        private readonly DrawFailureRepository $failures,
    ) {}

    public function run(string $key): void
    {
        match ($key) {
            'database' => $this->db->ping(),
            'beacon' => $this->beacon->latest(),
            'draw_failures' => $this->drawFailures(),
            'audit_chain' => $this->auditChain(),
            'spool' => $this->spool(),
            default => throw new RuntimeException("Unknown monitor $key"),
        };
    }

    private function drawFailures(): void
    {
        $n = $this->failures->countOfficialSince(now()->subMinutes(10));
        if ($n > 0) {
            throw new RuntimeException("$n official draw attempt(s) failed in the last 10 minutes.");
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
