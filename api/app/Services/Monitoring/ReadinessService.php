<?php

namespace App\Services\Monitoring;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use App\Repositories\Database;
use Throwable;

/** Whether everything a draw needs is reachable. */
class ReadinessService
{
    private const STORAGE = 'storage';

    public function __construct(private readonly Database $database) {}

    /** @return array{healthy: bool, checks: array<string, HealthState>} */
    public function check(): array
    {
        $checks = [];
        try {
            $this->database->ping();
            $checks[MonitorKey::Database->value] = HealthState::Ok;
        } catch (Throwable) {
            $checks[MonitorKey::Database->value] = HealthState::Failing;
        }
        $checks[self::STORAGE] = HealthState::of(is_writable(storage_path('app')));

        return ['healthy' => ! in_array(HealthState::Failing, $checks, true), 'checks' => $checks];
    }
}
