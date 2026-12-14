<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\SeedDemoUsers;
use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(SeedDemoUsers::class)]
class SeedDemoUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_one_admin_and_one_official_and_can_run_again(): void
    {
        $this->artisan('users:seed-demo')->assertSuccessful();
        $this->artisan('users:seed-demo')->assertSuccessful();

        $this->assertSame([Role::Admin, Role::Official], User::orderBy('role')->pluck('role')->all());
        $this->assertTrue(Hash::check('password123!#', User::where('role', Role::Admin)->value('password')));
    }

    public function test_refused_in_production_without_force(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('users:seed-demo')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
