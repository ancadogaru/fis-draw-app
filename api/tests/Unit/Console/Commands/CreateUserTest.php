<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\CreateUser;
use App\Domain\Access\Role;
use App\Domain\Access\TokenAbility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CreateUser::class)]
class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_user_with_a_token(): void
    {
        $this->artisan('user:create', ['email' => 'td@example.test', '--role' => 'official'])->assertSuccessful();

        $user = User::where('email', 'td@example.test')->firstOrFail();
        $this->assertSame(Role::Official, $user->role);
        $this->assertSame('td', $user->name);
        $this->assertSame(Role::Official->abilities(), $user->tokens()->first()->abilities);
    }

    public function test_a_viewer_gets_a_read_only_token(): void
    {
        $this->artisan('user:create', ['email' => 'v@example.test', '--role' => 'viewer'])->assertSuccessful();
        $this->assertSame([TokenAbility::DrawsRead->value], User::firstOrFail()->tokens()->first()->abilities);
    }

    public function test_an_unknown_role_is_refused(): void
    {
        $this->artisan('user:create', ['email' => 'x@example.test', '--role' => 'king'])->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
