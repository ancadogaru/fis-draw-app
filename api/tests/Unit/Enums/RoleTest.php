<?php

namespace Tests\Unit\Enums;

use App\Enums\Role;
use App\Enums\TokenAbility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Role::class)]
class RoleTest extends TestCase
{
    public function test_admins_and_officials_draw_viewers_only_read(): void
    {
        $this->assertTrue(Role::Admin->canDraw());
        $this->assertTrue(Role::Official->canDraw());
        $this->assertFalse(Role::Viewer->canDraw());
    }

    public function test_token_abilities_follow_the_role(): void
    {
        $this->assertSame([TokenAbility::DrawsCreate->value, TokenAbility::DrawsReadTest->value], Role::Official->abilities());
        $this->assertSame([TokenAbility::DrawsRead->value], Role::Viewer->abilities());
    }
}
