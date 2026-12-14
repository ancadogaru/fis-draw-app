<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Domain\Access\Role;
use App\Models\User;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentUserRepository::class)]
class EloquentUserRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentUserRepository $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = new EloquentUserRepository;
    }

    public function test_find_by_email(): void
    {
        $u = User::factory()->create(['email' => 'td@example.test']);
        $this->assertTrue($this->users->findByEmail('td@example.test')->is($u));
        $this->assertNull($this->users->findByEmail('nobody@example.test'));
    }

    public function test_save_by_email_creates_then_updates(): void
    {
        $this->users->saveByEmail('a@example.test', ['name' => 'A', 'password' => 'x', 'role' => Role::Official]);
        $this->users->saveByEmail('a@example.test', ['name' => 'B', 'password' => 'x', 'role' => Role::Admin]);

        $this->assertSame(1, User::count());
        $this->assertSame('B', User::first()->name);
    }

    public function test_create_if_missing_leaves_an_existing_user_alone(): void
    {
        User::factory()->create(['email' => 'a@example.test', 'name' => 'Kept']);
        $u = $this->users->createIfMissing('a@example.test', ['name' => 'New', 'password' => 'x', 'role' => Role::Official]);

        $this->assertSame('Kept', $u->name);
        $this->assertSame(1, User::count());
    }

    public function test_revoke_current_token_deletes_it(): void
    {
        $u = User::factory()->create();
        $token = $u->createToken('t');
        $u->withAccessToken($token->accessToken);

        $this->users->revokeCurrentToken($u);

        $this->assertSame(0, $u->tokens()->count());
    }
}
