<?php

namespace Tests\Feature;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.juntosefaz.url' => 'https://www.juntosefaz.com.br/gateway/api/v1',
            'services.juntosefaz.token' => 'test-token-123',
        ]);
    }

    public function test_creates_pix_payment_successfully(): void
    {
        Http::fake([
            '*/payments' => Http::response([
                'id' => 'payments_0123456789abcdef',
                'type' => 'payments',
                'status' => 'pending',
                'amount' => 39.9,
                'currency' => 'BRL',
                'reference' => 'pedido-1001',
                'method' => 'pix',
                'environment' => 'staging',
                'simulated' => true,
                'pix_code' => 'SIMULATED_PIX_NOT_PAYABLE_payments_0123456789abcdef',
            ], 201),
        ]);

        $response = $this->postJson('/api/payments', [
            'amount' => 39.90,
            'currency' => 'BRL',
            'method' => 'pix',
            'reference' => 'pedido-1001',
            'customer_name' => 'Maria Silva',
            'customer_email' => 'maria@example.com',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.gateway_id', 'payments_0123456789abcdef')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.pix_code', 'SIMULATED_PIX_NOT_PAYABLE_payments_0123456789abcdef');

        $this->assertDatabaseHas('payments', [
            'reference' => 'pedido-1001',
            'gateway_id' => 'payments_0123456789abcdef',
            'status' => 'pending',
        ]);
    }

    public function test_validates_required_fields_on_create(): void
    {
        $response = $this->postJson('/api/payments', [
            'amount' => -10,
            'method' => 'invalid_method',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'method']);
    }

    public function test_handles_gateway_unauthorized_error_gracefully(): void
    {
        Http::fake([
            '*/payments' => Http::response(['error' => 'invalid_token'], 401),
        ]);

        $response = $this->postJson('/api/payments', [
            'amount' => 50.00,
            'method' => 'pix',
            'reference' => 'pedido-erro-401',
        ]);

        $response->assertStatus(502)
            ->assertJsonPath('error', 'invalid_token')
            ->assertJsonPath('payment.status', 'failed');

        $this->assertDatabaseHas('payments', [
            'reference' => 'pedido-erro-401',
            'status' => 'failed',
            'error_code' => 'invalid_token',
        ]);
    }

    public function test_returns_503_when_gateway_token_is_missing(): void
    {
        config(['services.juntosefaz.token' => null]);

        $response = $this->postJson('/api/payments', [
            'amount' => 25.00,
            'method' => 'pix',
            'reference' => 'pedido-sem-token',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('error', 'gateway_not_configured');
    }

    public function test_lists_and_filters_payments(): void
    {
        Payment::create([
            'reference' => 'ref-1',
            'amount' => 10,
            'currency' => 'BRL',
            'method' => 'pix',
            'status' => Payment::STATUS_APPROVED,
        ]);

        Payment::create([
            'reference' => 'ref-2',
            'amount' => 20,
            'currency' => 'BRL',
            'method' => 'credit_card',
            'status' => Payment::STATUS_PENDING,
        ]);

        $response = $this->getJson('/api/payments?status=approved');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'ref-1');
    }

    public function test_refunds_approved_payment_and_rejects_pending_payment(): void
    {
        Http::fake([
            '*/refunds' => Http::response([
                'id' => 'refunds_0123456789abcdef',
                'status' => 'approved',
            ], 201),
        ]);

        $approved = Payment::create([
            'gateway_id' => 'payments_abc',
            'reference' => 'ref-approved',
            'amount' => 100,
            'currency' => 'BRL',
            'method' => 'pix',
            'status' => Payment::STATUS_APPROVED,
        ]);

        $pending = Payment::create([
            'reference' => 'ref-pending',
            'amount' => 100,
            'currency' => 'BRL',
            'method' => 'pix',
            'status' => Payment::STATUS_PENDING,
        ]);

        $this->postJson("/api/payments/{$approved->id}/refund", ['reason' => 'Desistência'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->postJson("/api/payments/{$pending->id}/refund")
            ->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_payment_status');
    }
}
