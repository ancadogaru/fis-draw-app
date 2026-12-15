<?php

namespace Tests\Unit\Services\Monitoring;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use App\Repositories\Database;
use App\Services\Monitoring\ReadinessService;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ReadinessService::class)]
class ReadinessServiceTest extends TestCase
{
    public function test_database_down_makes_the_service_unready(): void
    {
        $database = $this->createMock(Database::class);
        $database->method('ping')->willThrowException(new \RuntimeException('gone'));

        $result = (new ReadinessService($database))->check();

        $this->assertFalse($result['healthy']);
        $this->assertSame(HealthState::Failing, $result['checks'][MonitorKey::Database->value]);
    }

    public function test_reachable_database_is_ok(): void
    {
        $result = (new ReadinessService($this->createMock(Database::class)))->check();

        $this->assertSame(HealthState::Ok, $result['checks'][MonitorKey::Database->value]);
        $this->assertArrayHasKey('storage', $result['checks']);
    }
}
