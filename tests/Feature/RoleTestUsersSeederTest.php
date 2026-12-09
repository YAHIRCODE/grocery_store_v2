<?php

namespace Tests\Feature;

use Database\Seeders\RoleTestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleTestUsersSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_test_accounts_in_testing(): void
    {
        $this->seed(RoleTestUsersSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin.prueba@example.test']);
        $this->assertDatabaseHas('users', ['email' => 'almacen.prueba@example.test']);
    }

    public function test_does_not_create_known_password_accounts_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        // Directo y no con db:seed: en producción ese comando pide confirmación.
        $this->app->make(RoleTestUsersSeeder::class)->run();

        $this->assertDatabaseMissing('users', ['email' => 'admin.prueba@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'almacen.prueba@example.test']);
    }
}
