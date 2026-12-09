<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientDebt;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreditLimitTest extends TestCase
{
    use RefreshDatabase;

    private function client(float $limit): Client
    {
        return Client::create([
            'first_name' => 'Rosa', 'last_name' => 'García', 'phone' => '3311112222',
            'email' => 'rosa@example.mx', 'credit_limit' => $limit,
        ]);
    }

    private function sellOnCredit(?int $clientId, int $quantity)
    {
        $this->loginAsAdmin();
        $this->createCashRegister();
        $product = $this->createProduct(['price' => 100, 'stock' => 50]);

        return $this->postJson('/api/sales', [
            'products' => [['product_id' => $product->id, 'quantity' => $quantity]],
            'payment_method' => 'credit',
            'client_id' => $clientId,
        ]);
    }

    private function debt(Client $client, float $balance, string $status): void
    {
        ClientDebt::create([
            'client_id' => $client->id, 'sale_group_id' => (string) Str::uuid(),
            'start_date' => '2026-01-01', 'due_date' => '2026-01-15',
            'balance_due' => $balance, 'original_amount' => 500, 'status' => $status,
        ]);
    }

    public function test_acepta_una_venta_dentro_de_lo_disponible(): void
    {
        $client = $this->client(500);
        $this->debt($client, 200, 'pending');
        $this->debt($client, 0, 'paid');

        $this->sellOnCredit($client->id, 3)->assertStatus(201);
    }

    public function test_rechaza_si_lo_que_debe_mas_la_venta_pasa_el_limite(): void
    {
        $client = $this->client(500);
        $this->debt($client, 250, 'overdue');

        $this->sellOnCredit($client->id, 3)->assertStatus(422)->assertJsonPath('credito_disponible', 250);
        $this->assertSame(0, Sale::count());
    }

    public function test_rechaza_credito_sin_cliente(): void
    {
        $this->sellOnCredit(null, 1)->assertStatus(422);
        $this->assertSame(0, Sale::count());
    }
}
