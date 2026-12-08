<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Transaction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPageThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const LIMIT_PER_MINUTE = 30;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_thirty_first_request_within_a_minute_returns_429_including_guessed_invoices(): void
    {
        $transaction = $this->createTransaction();
        $orderUrl = route('order.show', ['invoice' => $transaction->invoice_number]);

        $this->get($orderUrl)->assertOk();
        for ($i = 2; $i <= self::LIMIT_PER_MINUTE; $i++) {
            $this->get(route('order.show', ['invoice' => sprintf('INV-20261208-%05d', $i)]))->assertNotFound();
        }
        $response = $this->get($orderUrl);

        $response->assertTooManyRequests();
        $response->assertHeader('Retry-After');
    }

    public function test_order_page_views_do_not_consume_payment_route_quota(): void
    {
        $transaction = $this->createTransaction();
        for ($i = 0; $i < self::LIMIT_PER_MINUTE; $i++) {
            $this->get(route('order.show', ['invoice' => $transaction->invoice_number]))->assertOk();
        }

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('register.process_payment'));

        $this->assertNotSame(429, $response->getStatusCode());
    }

    private function createTransaction(): Transaction
    {
        return Transaction::create([
            'event_id' => Event::firstOrFail()->id,
            'invoice_number' => 'INV-20261208-ABCDE',
            'tripay_merchant_ref' => 'TRX-THROTTLE-01',
            'buyer_name' => 'Pembeli Sah',
            'buyer_email' => 'pembeli@example.com',
            'buyer_phone' => '081234567890',
            'subtotal' => 175000,
            'fee_amount' => 4500,
            'grand_total' => 179500,
            'payment_method' => 'QRIS',
            'payment_channel_code' => 'QRIS',
            'status' => 'UNPAID',
            'expires_at' => now()->addHour(),
        ]);
    }
}
