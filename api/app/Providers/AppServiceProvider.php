<?php

namespace App\Providers;

use App\Domain\Drand\DrandClient;
use App\Services\Signing\Signer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DrandClient::class, fn () => DrandClient::fromConfig());
        $this->app->singleton(Signer::class, fn () => Signer::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
