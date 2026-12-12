<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_demo_users_are_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('users:seed-demo')->assertFailed();
    }
}
