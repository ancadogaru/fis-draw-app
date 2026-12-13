<?php

namespace Tests\Unit\Services\Monitoring;

use App\Domain\Randomness\BeaconUnavailable;
use App\Models\DrawFailure;
use App\Services\Failures\FailureRecorder;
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
        @unlink(FailureRecorder::spoolPath());
        parent::tearDown();
    }

    public function test_healthy_checks_pass(): void
    {
        $this->fakeDrand();
        foreach (['database', 'beacon', 'draw_failures', 'audit_chain', 'spool'] as $key) {
            app(HealthChecks::class)->run($key);
        }
        $this->addToAssertionCount(5);
    }

    public function test_drand_check_fails_when_the_beacon_is_down(): void
    {
        $this->fakeDrand();
        $this->drandDown = true;
        $this->expectException(BeaconUnavailable::class);
        app(HealthChecks::class)->run('beacon');
    }

    public function test_a_recent_official_failure_fails_the_check_and_an_old_one_does_not(): void
    {
        app(FailureRecorder::class)->record('persist', new RuntimeException('x'), ['mode' => 'official']);
        $this->travel(11)->minutes();
        app(HealthChecks::class)->run('draw_failures');

        app(FailureRecorder::class)->record('persist', new RuntimeException('x'), ['mode' => 'official']);
        $this->expectExceptionMessage('1 official draw attempt(s) failed');
        app(HealthChecks::class)->run('draw_failures');
    }

    public function test_test_mode_failures_do_not_count(): void
    {
        app(FailureRecorder::class)->record('persist', new RuntimeException('x'), ['mode' => 'test']);
        app(HealthChecks::class)->run('draw_failures');
        $this->assertSame(1, DrawFailure::count());
    }

    public function test_a_non_empty_spool_fails(): void
    {
        @mkdir(dirname(FailureRecorder::spoolPath()), 0775, true);
        file_put_contents(FailureRecorder::spoolPath(), "{}\n");
        $this->expectException(RuntimeException::class);
        app(HealthChecks::class)->run('spool');
    }

    public function test_an_unknown_monitor_key_fails(): void
    {
        $this->expectExceptionMessage('Unknown monitor nope');
        app(HealthChecks::class)->run('nope');
    }
}
