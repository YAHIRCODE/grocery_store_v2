<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\ServerAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ServerAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_una_cuenta_por_rol_sin_duplicar(): void
    {
        config(['app.accounts_password' => 'clave-de-prueba']);

        $this->seed(ServerAccountsSeeder::class);
        $this->seed(ServerAccountsSeeder::class);

        $this->assertSame(3, User::count());
        $this->assertSame(3, Employee::count());
        $roles = User::with('role')->get()->pluck('role.name')->sort()->values()->all();
        $this->assertSame(['Administrador', 'Almacenista', 'Cajero'], $roles);
        $this->assertTrue(Hash::check('clave-de-prueba', User::first()->password));
    }

    public function test_sin_contrasena_no_crea_nada(): void
    {
        config(['app.accounts_password' => null]);

        $this->seed(ServerAccountsSeeder::class);

        $this->assertSame(0, User::count());
    }
}
