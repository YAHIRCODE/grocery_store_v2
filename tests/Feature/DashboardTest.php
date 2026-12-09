<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $local): void
    {
        $this->travelTo(Carbon::parse($local, 'America/Mexico_City')->utc());
    }

    private function sell(int $productId, int $quantity = 1): string
    {
        return $this->postJson('/api/sales', [
            'products' => [['product_id' => $productId, 'quantity' => $quantity]],
            'payment_method' => 'transfer',
            'transfer_amount' => 18 * $quantity,
        ])->assertStatus(201)->json('sale_group_id');
    }

    private function seedStore(): int
    {
        $this->loginAsAdmin();
        $this->createCashRegister();

        return $this->createProduct(['price' => 18, 'purchase_price' => 12, 'stock' => 10, 'min_stock' => 8])->id;
    }

    public function test_evening_sale_counts_for_the_store_day(): void
    {
        $product = $this->seedStore();
        $this->at('2026-03-10 18:30'); // en UTC ya es día 11
        $this->sell($product, 2);
        $this->at('2026-03-10 23:00');

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('ventasHoy', 1)
            ->assertJsonPath('ventasData.6', 36)
            ->assertJsonPath('gananciaData.6', 12)
            ->assertJsonPath('ultimasVentas.0.fecha', '2026-03-10T18:30:00-06:00')
            ->assertJsonPath('ultimasVentas.0.transfer_amount', 36)
            ->assertJsonPath('ultimasVentas.0.renglones', 1)
            ->assertJsonPath('ultimasVentas.0.productos.0.importe', 36)
            ->assertJsonPath('masVendidosHoy.0.cantidad', 2)
            ->assertJsonPath('productosStockBajo.0.stock', 8);

        $this->at('2026-03-11 08:00');
        $this->getJson('/api/dashboard')->assertJsonPath('ventasHoy', 0)->assertJsonPath('ventasData.5', 36);
    }

    public function test_cancelled_ticket_is_listed_but_not_counted(): void
    {
        $product = $this->seedStore();
        $ticket = $this->sell($product);
        $this->postJson("/api/sales/group/{$ticket}/cancel")->assertOk();

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('ventasHoy', 0)
            ->assertJsonPath('canceladosHoy', 1)
            ->assertJsonPath('ultimasVentas.0.status', 'cancelled')
            ->assertJsonPath('ultimasVentas.0.total', 18)
            ->assertJsonPath('masVendidosHoy', []);
    }

    public function test_ventas_is_an_object_when_empty(): void
    {
        $this->loginAsAdmin();

        $this->assertStringContainsString('"ventas":{}', $this->getJson('/api/dashboard')->getContent());
    }

    public function test_sales_can_be_filtered_by_date_and_paginated_by_ticket(): void
    {
        $product = $this->seedStore();
        $this->at('2026-03-09 12:00');
        $this->sell($product);
        $this->at('2026-03-10 20:00');
        $this->sell($product);
        $this->at('2026-03-10 21:00');
        $this->sell($product);

        $this->getJson('/api/sales')->assertOk()->assertJsonCount(3, 'data')->assertJsonMissingPath('meta');
        $this->getJson('/api/sales?desde=2026-03-10&hasta=2026-03-10')->assertJsonCount(2, 'data');
        $this->getJson('/api/sales?hasta=2026-03-09')->assertJsonCount(1, 'data');
        $this->getJson('/api/sales?per_page=2&page=2')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/sales?desde=2026-03-10&hasta=2026-03-09')->assertStatus(422);
    }

    public function test_csv_report_uses_the_store_day_and_time(): void
    {
        $product = $this->seedStore();
        $this->at('2026-03-10 18:30');
        $this->sell($product);

        $csv = $this->get('/api/reportes/dashboard/csv')->assertOk()->streamedContent();

        $this->assertStringContainsString('10/03/2026,18.00', $csv);
        $this->assertStringContainsString('10/03/2026 18:30', $csv);
    }
}
