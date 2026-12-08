<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_success(): void
    {
        $this->createAdmin();

        $response = $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['user']);
    }

    public function test_login_wrong_password(): void
    {
        $this->createAdmin();

        $response = $this->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401);
    }

    public function test_login_missing_fields(): void
    {
        $response = $this->postJson('/api/login', []);

        $response->assertStatus(422);
    }

    public function test_me_returns_user(): void
    {
        $this->loginAsAdmin();

        $response = $this->getJson('/api/me', $this->authHeaders());

        $response->assertStatus(200)
            ->assertJsonPath('id', $this->adminUser->id);
    }

    public function test_me_unauthenticated(): void
    {
        $response = $this->getJson('/api/me');

        $response->assertStatus(401);
    }

    public function test_logout_success(): void
    {
        $this->createAdmin();

        $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ]);

        $response = $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/logout');

        $response->assertStatus(200);
    }

    public function test_logout_unauthenticated(): void
    {
        $response = $this->postJson('/api/logout');

        $response->assertStatus(401);
    }

    public function test_mobile_login_returns_token(): void
    {
        $this->createAdmin();

        // Sin Referer/Origin de un dominio stateful: así llega la app móvil.
        $response = $this->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'role', 'employee']]);
    }

    public function test_web_login_does_not_return_token(): void
    {
        $this->createAdmin();

        $response = $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)->assertJsonMissingPath('token');
    }

    public function test_mobile_token_authenticates_and_logout_revokes_it(): void
    {
        $this->createAdmin();

        $token = $this->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ])->json('token');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', ['Authorization' => "Bearer $token"])
            ->assertStatus(200)
            ->assertJsonPath('email', 'admin@test.com');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/logout', [], ['Authorization' => "Bearer $token"])
            ->assertStatus(200);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', ['Authorization' => "Bearer $token"])
            ->assertStatus(401);
    }
}
