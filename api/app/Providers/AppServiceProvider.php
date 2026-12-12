<?php

namespace App\Providers;

use App\Domain\Drand\DrandClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DrandClient::class, fn () => DrandClient::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
