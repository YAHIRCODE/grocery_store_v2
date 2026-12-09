<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientDebt;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditSaleTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
        $this->createCashRegister();
        $this->product = $this->createProduct(['price' => 100, 'stock' => 50]);
        $this->client = $this->createClient(['credit_limit' => 500]);
    }

    private function sellOnCredit(int $quantity, ?int $clientId = null)
    {
        return $this->postJson('/api/sales', [
            'products' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
            'payment_method' => 'credit',
            'client_id' => $clientId ?? $this->client->id,
        ]);
    }

    private function registerDebt(string $ticket, float $total): void
    {
        $this->postJson('/api/client-debts', [
            'client_id' => $this->client->id, 'sale_group_id' => $ticket,
            'start_date' => '2026-01-01', 'due_date' => '2026-01-15',
            'balance_due' => $total, 'original_amount' => $total, 'status' => 'pending',
        ])->assertStatus(201);
    }

    public function test_limit_counts_what_the_client_already_owes(): void
    {
        $ticket = $this->sellOnCredit(3)->assertStatus(201)->json('sale_group_id');
        $this->registerDebt($ticket, 300);

        $this->sellOnCredit(3)->assertStatus(422)->assertJsonPath('credito_disponible', 200);
        $this->sellOnCredit(2)->assertStatus(201);
    }

    public function test_cancelling_a_credit_sale_removes_the_debt(): void
    {
        $ticket = $this->sellOnCredit(2)->json('sale_group_id');
        $this->registerDebt($ticket, 200);

        $this->postJson("/api/sales/group/{$ticket}/cancel")->assertOk();

        $debt = ClientDebt::first();
        $this->assertEquals(0, $debt->balance_due);
        $this->assertSame('paid', $debt->status);
    }

    public function test_a_credit_line_cannot_be_edited(): void
    {
        $this->sellOnCredit(1)->assertStatus(201);

        $this->putJson('/api/sales/' . Sale::first()->id, ['product_id' => $this->product->id, 'quantity' => 2])
            ->assertStatus(422);
        $this->assertEquals(49, $this->product->fresh()->stock);
    }
}
