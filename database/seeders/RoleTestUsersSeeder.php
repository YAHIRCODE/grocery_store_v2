<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas de prueba por rol (solo desarrollo local).
 * Contraseña de todas: "password", igual que la cuenta de UserFactory.
 *
 *   php artisan db:seed --class=RoleTestUsersSeeder
 *
 * Es idempotente: si la cuenta ya existe no la duplica ni le cambia nada.
 */
class RoleTestUsersSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['email' => 'admin.prueba@example.test', 'name' => 'Admin Prueba', 'role' => 'Administrador'],
            ['email' => 'almacen.prueba@example.test', 'name' => 'Almacén Prueba', 'role' => 'Almacenista'],
        ];

        foreach ($accounts as $a) {
            $roleId = Role::where('name', $a['role'])->value('id');
            if (! $roleId) {
                $this->command?->warn("No existe el rol {$a['role']}; se omite {$a['email']}.");
                continue;
            }
            User::firstOrCreate(
                ['email' => $a['email']],
                ['name' => $a['name'], 'password' => Hash::make('password'), 'role_id' => $roleId, 'is_active' => true],
            );
        }
    }
}
