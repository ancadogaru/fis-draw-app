<?php

namespace Tests\Unit\Domain\Access;

use App\Domain\Access\Permission;
use App\Domain\Access\UserCanAdminister;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Gate;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserCanAdminister::class)]
class UserCanAdministerTest extends TestCase
{
    private function guard(bool $allowed): UserCanAdminister
    {
        $gate = new Gate(new Container, fn () => (object) []);
        $gate->define(Permission::Administer->value, fn () => $allowed);

        return new UserCanAdminister($gate);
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
