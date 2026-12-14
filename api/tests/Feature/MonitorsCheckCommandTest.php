<?php

namespace Tests\Feature;

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\MonitorKey;
use Database\Seeders\MonitorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** php artisan monitors:check, as the scheduler runs it every 30 seconds. */
class MonitorsCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_runs_every_monitor_and_prints_its_state(): void
    {
        $this->fakeDrand();
        $this->seed(MonitorSeeder::class);

        $run = $this->artisan('monitors:check')->assertSuccessful();
        foreach (MonitorKey::cases() as $key) {
            $run->expectsOutputToContain(str_pad($key->value, 16).HealthState::Ok->value);
        }
    }
}
