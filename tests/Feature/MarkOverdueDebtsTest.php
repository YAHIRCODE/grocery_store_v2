<?php

namespace Tests\Feature;

use App\Models\ClientDebt;
use App\Models\SupplierDebt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarkOverdueDebtsTest extends TestCase
{
    use RefreshDatabase;

    private function debt(array $attrs): ClientDebt
    {
        // sale_group_id explícito: la factory a veces lo deja en null y la columna no lo acepta
        return ClientDebt::factory()->create($attrs + ['sale_group_id' => (string) Str::uuid()]);
    }

    public function test_marks_only_past_due_client_debts_as_overdue(): void
    {
        $vencida = $this->debt(['due_date' => now()->subDays(3)->toDateString()]);
        $hoy = $this->debt(['due_date' => now()->toDateString()]);
        $futura = $this->debt(['due_date' => now()->addDays(5)->toDateString()]);
        $pagada = $this->debt(['due_date' => now()->subDays(3)->toDateString(), 'status' => 'paid']);

        $this->artisan('debts:mark-overdue')->assertSuccessful();

        $this->assertSame('overdue', $vencida->fresh()->status);
        $this->assertSame('pending', $hoy->fresh()->status);
        $this->assertSame('pending', $futura->fresh()->status);
        $this->assertSame('paid', $pagada->fresh()->status);
    }

    public function test_does_not_touch_supplier_debts(): void
    {
        // supplier_debts no tiene due_date: antes el comando fallaba aquí.
        $deuda = SupplierDebt::factory()->create();

        $this->artisan('debts:mark-overdue')->assertSuccessful();

        $this->assertSame('pending', $deuda->fresh()->status);
    }
}
