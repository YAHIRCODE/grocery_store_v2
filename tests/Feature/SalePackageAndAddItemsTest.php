<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalePackageAndAddItemsTest extends TestCase
{
    use RefreshDatabase;

    private Product $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
        $this->createCashRegister();
        $this->juice = $this->createProduct(['price' => 12, 'stock' => 24]);
        $this->juice->saleUnits()->create(['unit_type' => 'package', 'package_size' => 6, 'unit_price' => 60]);
    }

    private function line(int $quantity, string $type = 'unit'): array
    {
        return ['product_id' => $this->juice->id, 'quantity' => $quantity, 'sale_unit_type' => $type];
    }

    private function sell(array $lines, float $cash)
    {
        return $this->postJson('/api/sales', ['products' => $lines, 'payment_method' => 'cash', 'cash_amount' => $cash]);
    }

    private function stock(): int
    {
        return (int) $this->juice->fresh()->stock;
    }

    public function test_package_charges_package_price_and_takes_the_pieces(): void
    {
        $ticket = $this->sell([$this->line(2, 'package')], 150)->assertStatus(201)
            ->assertJsonPath('total', 120)->assertJsonPath('change_amount', 30)
            ->json('sale_group_id');
        $this->assertSame(12, $this->stock());
        $this->assertSame(12, (int) Sale::first()->quantity);

        $this->postJson("/api/sales/group/{$ticket}/cancel")->assertOk();
        $this->assertSame(24, $this->stock());
    }

    public function test_pieces_and_packages_of_one_product_cannot_exceed_stock_together(): void
    {
        $this->sell([$this->line(3, 'package'), $this->line(7)], 500)->assertStatus(400);
        $this->assertSame(24, $this->stock());
        $this->assertSame(0, Sale::count());
    }

    public function test_package_without_configuration_is_rejected(): void
    {
        $other = $this->createProduct(['price' => 5, 'stock' => 10]);

        $this->sell([['product_id' => $other->id, 'quantity' => 1, 'sale_unit_type' => 'package']], 100)->assertStatus(422);
    }

    public function test_editing_a_package_line_recalculates_it(): void
    {
        $this->sell([$this->line(1, 'package')], 60)->assertStatus(201);

        $this->putJson('/api/sales/' . Sale::first()->id, $this->line(4, 'package') + ['additional_cash' => 180])
            ->assertOk();
        $this->assertSame(0, $this->stock());
        $this->assertEquals(240, Sale::first()->total_price);
    }

    public function test_add_items_charges_only_the_new_lines(): void
    {
        $ticket = $this->sell([$this->line(1)], 12)->json('sale_group_id');
        $url = "/api/sales/group/{$ticket}/add-items";

        $this->postJson($url, ['products' => [$this->line(1, 'package')], 'additional_cash' => 50])
            ->assertStatus(422)->assertJsonPath('faltante', 10);
        $this->postJson($url, ['products' => [$this->line(1, 'package')], 'additional_card' => 70])
            ->assertStatus(422);

        $this->postJson($url, ['products' => [$this->line(1, 'package'), $this->line(2)], 'additional_cash' => 100])
            ->assertStatus(201)
            ->assertJsonPath('gran_total', 96)
            ->assertJsonPath('cambio_a_entregar', 16)
            ->assertJsonCount(2, 'nuevas_lineas');

        $this->assertSame(3, Sale::where('sale_group_id', $ticket)->count());
        $this->assertEquals(96, Sale::sum('cash_amount'));
        $this->assertSame(15, $this->stock());
    }

    public function test_add_items_rejects_cancelled_and_credit_tickets(): void
    {
        $cancelled = $this->sell([$this->line(1)], 12)->json('sale_group_id');
        $this->postJson("/api/sales/group/{$cancelled}/cancel")->assertOk();

        $credit = $this->postJson('/api/sales', [
            'products' => [$this->line(1)], 'payment_method' => 'credit', 'client_id' => $this->createClient()->id,
        ])->assertStatus(201)->json('sale_group_id');

        $body = ['products' => [$this->line(1)], 'additional_cash' => 12];
        $this->postJson("/api/sales/group/{$cancelled}/add-items", $body)->assertStatus(400);
        $this->postJson("/api/sales/group/{$credit}/add-items", $body)->assertStatus(422);
        $this->postJson('/api/sales/group/no-existe/add-items', $body)->assertStatus(404);
    }
}
