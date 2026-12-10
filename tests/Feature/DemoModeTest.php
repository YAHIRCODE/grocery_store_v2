<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_blocks_employee_and_role_changes(): void
    {
        config(['app.demo' => true]);
        $this->loginAsAdmin();

        $this->postJson('/api/roles', ['name' => 'Intruso'], $this->authHeaders())
            ->assertStatus(403);
        $this->deleteJson('/api/employees/1', [], $this->authHeaders())
            ->assertStatus(403);

        // Leer sí se permite
        $this->getJson('/api/employees', $this->authHeaders())->assertStatus(200);
    }

    public function test_outside_demo_admin_can_manage_roles(): void
    {
        config(['app.demo' => false]);
        $this->loginAsAdmin();

        $this->postJson('/api/roles', ['name' => 'Supervisor', 'description' => 'Rol de prueba'], $this->authHeaders())
            ->assertSuccessful();
    }
}
