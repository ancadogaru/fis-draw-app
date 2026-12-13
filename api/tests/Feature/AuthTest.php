<?php

namespace Tests\Feature;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_users_can_get_a_token_and_draw(): void
    {
        $this->fakeDrand();
        $this->artisan('users:seed-demo')->assertSuccessful();

        $this->postJson('/auth/token', ['email' => 'official@fis-draw.local', 'password' => 'wrong'])->assertUnprocessable();
        $token = $this->postJson('/auth/token', ['email' => 'official@fis-draw.local', 'password' => 'password123!#'])
            ->assertCreated()->assertJsonPath('user.role', 'official')->json('token');

        $this->withToken($token)->postJson('/draws', ['athletes' => $this->athletes(3)])->assertCreated();

        $this->postJson('/auth/token', ['email' => 'admin@fis-draw.local', 'password' => 'password123!#'])
            ->assertCreated()->assertJsonPath('user.role', 'admin');
    }

    public function test_the_api_uses_bearer_tokens_only_so_a_same_origin_browser_needs_no_csrf_token(): void
    {
        // With statefulApi(), Sanctum treats a request from localhost:8080 (Swagger UI, the Vue app) as a
        // cookie session and wants a CSRF token: POST /auth/token answered 419. Laravel skips the CSRF check
        // in tests, so a request cannot show the 419 here; check the middleware itself instead.
        $api = $this->app->make(Kernel::class)->getMiddlewareGroups()['api'] ?? [];

        $this->assertNotContains(EnsureFrontendRequestsAreStateful::class, $api);
    }

    public function test_a_request_without_a_token_gets_401_json_even_without_an_accept_header(): void
    {
        $this->get('/audit-events')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
        $this->post('/draws', [])->assertUnauthorized();
    }

    public function test_demo_users_are_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('users:seed-demo')->assertFailed();
    }
}
