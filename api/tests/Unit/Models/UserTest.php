<?php

namespace Tests\Unit\Models;

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(User::class)]
class UserTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    public static function roles(): array
    {
        return ['admin' => [Role::Admin, true, true], 'official' => [Role::Official, true, false], 'viewer' => [Role::Viewer, false, false]];
    }

    #[DataProvider('roles')]
    public function test_permissions_follow_the_role(Role $role, bool $canDraw, bool $isAdmin): void
    {
        $user = new User(['role' => $role]);
        $this->assertSame($canDraw, $user->canDraw());
        $this->assertSame($isAdmin, $user->isAdmin());
    }

    public function test_a_new_user_is_a_viewer(): void
    {
        $this->assertSame(Role::Viewer, (new User)->role);
    }

    public function test_issued_tokens_carry_the_role_abilities(): void
    {
        $user = User::factory()->create(['role' => Role::Official]);
        $token = $user->issueToken('t', 1);

        $this->assertSame(Role::Official->abilities(), $token->accessToken->abilities);
        $this->assertTrue($token->accessToken->expires_at->between(now()->addMinutes(59), now()->addHour()));
    }
}
