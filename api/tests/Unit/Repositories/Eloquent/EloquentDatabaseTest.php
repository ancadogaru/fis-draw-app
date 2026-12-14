<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Eloquent\EloquentDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(EloquentDatabase::class)]
class EloquentDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_returns_the_result_of_the_work(): void
    {
        $this->assertSame(42, (new EloquentDatabase)->transaction(fn () => 42));
    }

    public function test_transaction_rolls_back_when_the_work_throws(): void
    {
        try {
            (new EloquentDatabase)->transaction(function () {
                User::factory()->create();
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, User::count());
    }

    public function test_ping_reaches_the_database(): void
    {
        (new EloquentDatabase)->ping();
        $this->addToAssertionCount(1);
    }
}
