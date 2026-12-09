<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Una cuenta por rol para el servidor. La contraseña sale de la variable de
 * entorno CUENTAS_PASSWORD (nunca del repositorio). Sin ella no hace nada.
 * Se puede repetir: no duplica cuentas y deja la contraseña igual a la variable.
 */
class ServerAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) config('app.accounts_password');

        if (strlen($password) < 10) {
            $this->command?->warn('CUENTAS_PASSWORD falta o tiene menos de 10 caracteres; no se crean cuentas.');

            return;
        }

        $cuentas = [
            ['email' => 'admin@abarroteskaty.test', 'role' => 'Administrador', 'first_name' => 'Admin', 'payroll' => 'SRV-ADM'],
            ['email' => 'cajero@abarroteskaty.test', 'role' => 'Cajero', 'first_name' => 'Cajero', 'payroll' => 'SRV-CAJ'],
            ['email' => 'almacen@abarroteskaty.test', 'role' => 'Almacenista', 'first_name' => 'Almacén', 'payroll' => 'SRV-ALM'],
        ];

        foreach ($cuentas as $cuenta) {
            $user = User::updateOrCreate(
                ['email' => $cuenta['email']],
                [
                    'name' => $cuenta['first_name'] . ' Katy',
                    'password' => Hash::make($password),
                    'role_id' => Role::firstOrCreate(['name' => $cuenta['role']])->id,
                    'is_active' => true,
                ],
            );

            // Ventas, notas y cortes se firman con el empleado del usuario.
            Employee::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'first_name' => $cuenta['first_name'],
                    'last_name' => 'Katy',
                    'email' => $cuenta['email'],
                    'payroll_id' => $cuenta['payroll'],
                    'hourly_rate' => 0,
                    'is_active' => true,
                ],
            );
        }
    }
}
