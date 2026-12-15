<?php

namespace Tests\Unit\Domain\Access;

use App\Domain\Access\Permission;
use App\Domain\Access\UserCanDraw;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Gate;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserCanDraw::class)]
class UserCanDrawTest extends TestCase
{
    private function guard(bool $allowed): UserCanDraw
    {
        $gate = new Gate(new Container, fn () => (object) []);
        $gate->define(Permission::Draw->value, fn () => $allowed);

        return new UserCanDraw($gate);
    }

    public function test_passes_when_the_gate_allows(): void
    {
        ($this->guard(true))();

        $this->addToAssertionCount(1);
    }

    public function test_denies_with_an_authorization_exception_when_the_gate_refuses(): void
    {
        $this->expectException(AuthorizationException::class);

        ($this->guard(false))();
    }
}
