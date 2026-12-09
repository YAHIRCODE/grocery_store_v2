<?php

namespace Database\Seeders;

use App\Models\Employee;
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
        // Contraseña conocida: nunca crear estas cuentas fuera de desarrollo o pruebas.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('RoleTestUsersSeeder solo corre en local o testing; no se crean cuentas de prueba.');

            return;
        }

        $accounts = [
            ['email' => 'admin.prueba@example.test', 'name' => 'Admin Prueba', 'role' => 'Administrador', 'payroll' => 'PRUEBA-ADM'],
            ['email' => 'almacen.prueba@example.test', 'name' => 'Almacén Prueba', 'role' => 'Almacenista', 'payroll' => 'PRUEBA-ALM'],
        ];

        foreach ($accounts as $a) {
            $roleId = Role::where('name', $a['role'])->value('id');
            if (! $roleId) {
                $this->command?->warn("No existe el rol {$a['role']}; se omite {$a['email']}.");
                continue;
            }
            $user = User::firstOrCreate(
                ['email' => $a['email']],
                ['name' => $a['name'], 'password' => Hash::make('password'), 'role_id' => $roleId, 'is_active' => true],
            );

            // Notas de proveedor, ventas y cortes se firman con el empleado del usuario:
            // sin este registro la API responde "Empleado no encontrado".
            [$first, $last] = explode(' ', $a['name'], 2);
            Employee::firstOrCreate(
                ['user_id' => $user->id],
                ['first_name' => $first, 'last_name' => $last, 'email' => $a['email'], 'payroll_id' => $a['payroll'], 'hourly_rate' => 0, 'is_active' => true],
            );
        }
    }
}
