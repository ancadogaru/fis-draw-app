<?php

namespace Tests\Unit\Services\Monitoring;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\FailureStage;
use App\Domain\Monitoring\MonitorKey;
use App\Domain\Randomness\BeaconUnavailable;
use App\Models\DrawFailure;
use App\Services\Failures\FailureRecorder;
use App\Services\Failures\FailureSpool;
use App\Services\Monitoring\HealthChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(HealthChecks::class)]
class HealthChecksTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        @unlink(FailureSpool::path());
        parent::tearDown();
    }

    public function test_healthy_checks_pass(): void
    {
        $this->fakeDrand();
        foreach (MonitorKey::cases() as $key) {
            app(HealthChecks::class)->run($key);
        }
        $this->addToAssertionCount(count(MonitorKey::cases()));
    }

    public function test_drand_check_fails_when_the_beacon_is_down(): void
    {
        $this->fakeDrand();
        $this->drandDown = true;
        $this->expectException(BeaconUnavailable::class);
        app(HealthChecks::class)->run(MonitorKey::Beacon);
    }

    public function test_a_recent_official_failure_fails_the_check_and_an_old_one_does_not(): void
    {
        app(FailureRecorder::class)->record(FailureStage::Persist, new RuntimeException('x'), ['mode' => DrawMode::Official]);
        $this->travel(11)->minutes();
        app(HealthChecks::class)->run(MonitorKey::DrawFailures);

        app(FailureRecorder::class)->record(FailureStage::Persist, new RuntimeException('x'), ['mode' => DrawMode::Official]);
        $this->expectExceptionMessage('1 official draw attempt(s) failed');
        app(HealthChecks::class)->run(MonitorKey::DrawFailures);
    }

    public function test_test_mode_failures_do_not_count(): void
    {
        app(FailureRecorder::class)->record(FailureStage::Persist, new RuntimeException('x'), ['mode' => DrawMode::Test]);
        app(HealthChecks::class)->run(MonitorKey::DrawFailures);
        $this->assertSame(1, DrawFailure::count());
    }

    public function test_a_non_empty_spool_fails(): void
    {
        @mkdir(dirname(FailureSpool::path()), 0o775, true);
        file_put_contents(FailureSpool::path(), "{}\n");
        $this->expectException(RuntimeException::class);
        app(HealthChecks::class)->run(MonitorKey::Spool);
    }
}
