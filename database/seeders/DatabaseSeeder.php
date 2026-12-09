<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // En modo demo se siembra solo el conjunto ficticio de la demo pública.
        if (config('app.demo')) {
            $this->call(DemoSeeder::class);
            $this->call(ServerAccountsSeeder::class);

            return;
        }

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Administrador y Almacenista de prueba (contraseña: password)
        $this->call(RoleTestUsersSeeder::class);
        $this->call(ServerAccountsSeeder::class);
    }
}
