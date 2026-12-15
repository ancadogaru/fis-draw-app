<?php

namespace App\Providers;

use App\Domain\Access\Permission;
use App\Domain\Randomness\RandomnessBeacon;
use App\Domain\Randomness\RandomnessBeacons;
use App\Models\User;
use App\Repositories;
use App\Repositories\Eloquent;
use App\Services\DrawWriter;
use App\Services\Failures\FailureRecorder;
use App\Services\Failures\SpoolingFailureRecorder;
use App\Services\Signing\PemFileSigner;
use App\Services\Signing\Signer;
use App\Services\TransactionalDrawWriter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** The rate limiter on every endpoint that starts a draw, and its limit per account. */
    public const DRAWS_RATE_LIMITER = 'draws';

    public const DRAWS_PER_MINUTE = 10;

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

        // Writing draws and recording failures go through interfaces too, like the Signer in register().
        DrawWriter::class => TransactionalDrawWriter::class,
        FailureRecorder::class => SpoolingFailureRecorder::class,
    ];

    public function register(): void
    {
        $this->app->singleton(RandomnessBeacons::class, fn () => RandomnessBeacons::fromConfig());
        $this->app->bind(RandomnessBeacon::class, fn ($app) => $app->make(RandomnessBeacons::class)->configured());
        $this->app->singleton(Signer::class, fn () => PemFileSigner::fromConfig());
    }

    public function boot(): void
    {
        Gate::define(Permission::Draw->value, fn (User $user) => $user->canDraw());
        Gate::define(Permission::Administer->value, fn (User $user) => $user->isAdmin());

        // Each draw holds a PHP worker while it waits for the beacon round, so one account
        // cannot start more than this many draws (of any kind) a minute.
        RateLimiter::for(self::DRAWS_RATE_LIMITER, fn (Request $request) => Limit::perMinute(self::DRAWS_PER_MINUTE)
            ->by('user:'.($request->user()->id ?? $request->ip())));
    }
}
