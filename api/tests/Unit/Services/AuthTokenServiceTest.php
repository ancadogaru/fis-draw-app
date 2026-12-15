<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use App\Services\AuthTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AuthTokenService::class)]
class AuthTokenServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AuthTokenService
    {
        return new AuthTokenService(app(UserRepository::class), app(AuditLogger::class));
    }

    public function test_issues_a_token_for_the_right_password(): void
    {
        $user = User::factory()->create(['email' => 'td@example.test']);

        $issued = $this->service()->issue('td@example.test', 'password', 'laptop');

        $this->assertNotEmpty($issued['token']);
        $this->assertSame($user->id, $issued['user']['id']);
        $this->assertSame(1, $user->tokens()->where('name', 'laptop')->count());
    }

    public function test_refuses_a_wrong_password_and_an_unknown_email(): void
    {
        User::factory()->create(['email' => 'td@example.test']);

        foreach ([['td@example.test', 'nope'], ['nobody@example.test', 'password']] as [$email, $password]) {
            try {
                $this->service()->issue($email, $password, null);
                $this->fail('Expected the credentials to be refused.');
            } catch (ValidationException $refusal) {
                $this->assertArrayHasKey('email', $refusal->errors());
            }
        }
    }
}
