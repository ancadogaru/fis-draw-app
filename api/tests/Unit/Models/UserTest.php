<?php

namespace Tests\Unit\Models;

use App\Models\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(User::class)]
class UserTest extends TestCase
{
    public static function roles(): array
    {
        return ['admin' => ['admin', true, true], 'official' => ['official', true, false], 'viewer' => ['viewer', false, false], 'none' => [null, false, false]];
    }

    #[DataProvider('roles')]
    public function test_permissions_follow_the_role(?string $role, bool $canDraw, bool $isAdmin): void
    {
        $user = new User(['role' => $role]);
        $this->assertSame($canDraw, $user->canDraw());
        $this->assertSame($isAdmin, $user->isAdmin());
    }
}
