<?php

namespace App\Providers;

use App\Domain\Access\Permission;
use App\Domain\Randomness\RandomnessBeacon;
use App\Domain\Randomness\RandomnessBeacons;
use App\Models\User;
use App\Repositories;
use App\Repositories\Eloquent;
use App\Services\Signing\Signer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Storage is reached only through these interfaces. Moving off MySQL or
     * Eloquent means new implementations here; services and controllers stay as they are.
     *
     * @var array<string, mixed>
     */
    public array $singletons = [
        Repositories\Database::class => Eloquent\EloquentDatabase::class,
        Repositories\DrawRepository::class => Eloquent\EloquentDrawRepository::class,
        Repositories\AuditEventRepository::class => Eloquent\EloquentAuditEventRepository::class,
        Repositories\DrawFailureRepository::class => Eloquent\EloquentDrawFailureRepository::class,
        Repositories\RuleSetRepository::class => Eloquent\EloquentRuleSetRepository::class,
        Repositories\MonitoringRepository::class => Eloquent\EloquentMonitoringRepository::class,
        Repositories\UserRepository::class => Eloquent\EloquentUserRepository::class,
        Repositories\AthleteRepository::class => Eloquent\EloquentAthleteRepository::class,
        Repositories\DiceFallbackRepository::class => Eloquent\EloquentDiceFallbackRepository::class,
    ];

    public function register(): void
    {
        $this->app->singleton(RandomnessBeacons::class, fn () => RandomnessBeacons::fromConfig());
        $this->app->bind(RandomnessBeacon::class, fn ($app) => $app->make(RandomnessBeacons::class)->configured());
        $this->app->singleton(Signer::class, fn () => Signer::fromConfig());
    }

    public function boot(): void
    {
        Gate::define(Permission::Draw->value, fn (User $user) => $user->canDraw());
        Gate::define(Permission::Administer->value, fn (User $user) => $user->isAdmin());
    }
}
