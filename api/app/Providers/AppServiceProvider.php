<?php

namespace App\Providers;

use App\Domain\Randomness\RandomnessBeacon;
use App\Domain\Randomness\RandomnessBeacons;
use App\Services\Signing\Signer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RandomnessBeacons::class, fn () => RandomnessBeacons::fromConfig());
        $this->app->bind(RandomnessBeacon::class, fn ($app) => $app->make(RandomnessBeacons::class)->configured());
        $this->app->singleton(Signer::class, fn () => Signer::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
