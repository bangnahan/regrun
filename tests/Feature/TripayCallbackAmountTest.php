<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TripayCallbackAmountTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK_KEY = 'kunci-callback-nominal';

    private const GRAND_TOTAL = 204250;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SystemSetting::set('tripay_mode', 'production', 'tripay');
        SystemSetting::set('tripay_prod_private_key', self::CALLBACK_KEY, 'tripay');

        Http::preventStrayRequests();
        Http::fake([
            'api.mailketing.co.id/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
    }

    public function test_matching_total_amount_marks_transaction_as_paid(): void
    {
        $transaction = $this->createUnpaidTransaction();

        $response = $this->sendPaidCallback($transaction, ['total_amount' => self::GRAND_TOTAL]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    public function test_smaller_total_amount_is_rejected_and_logged(): void
    {
        Log::spy();
        $transaction = $this->createUnpaidTransaction();

        $response = $this->sendPaidCallback($transaction, ['total_amount' => 1]);

        $response->assertOk()->assertJson(['success' => false]);
        $this->assertSame('UNPAID', $transaction->fresh()->status);
        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context): bool => $context['invoice'] === $transaction->invoice_number
                && $context['received_amount'] === 1
                && (float) $context['expected_amount'] === (float) self::GRAND_TOTAL
        )->once();
    }

    public function test_larger_total_amount_is_rejected(): void
    {
        $transaction = $this->createUnpaidTransaction();

        $response = $this->sendPaidCallback($transaction, ['total_amount' => self::GRAND_TOTAL + 1]);

        $response->assertOk()->assertJson(['success' => false]);
        $this->assertSame('UNPAID', $transaction->fresh()->status);
    }

    public function test_missing_total_amount_still_marks_transaction_as_paid(): void
    {
        $transaction = $this->createUnpaidTransaction();

        $response = $this->sendPaidCallback($transaction, []);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    public function test_decimal_string_grand_total_matches_integer_total_amount(): void
    {
        $transaction = $this->createUnpaidTransaction();
        $this->assertSame('204250.00', $transaction->fresh()->grand_total);

        $response = $this->sendPaidCallback($transaction->fresh(), ['total_amount' => 204250]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    private function createUnpaidTransaction(): Transaction
    {
        return Transaction::create([
            'event_id' => Event::firstOrFail()->id,
            'invoice_number' => 'INV-20261208-NOMNL',
            'tripay_merchant_ref' => 'TRX-INV-20261208-NOMNL',
            'buyer_name' => 'Pelari',
            'buyer_email' => 'pelari@example.com',
            'buyer_phone' => '081234567890',
            'subtotal' => 200000,
            'fee_amount' => 4250,
            'grand_total' => self::GRAND_TOTAL,
            'payment_method' => 'QRIS',
            'payment_channel_code' => 'QRIS',
            'status' => 'UNPAID',
            'expires_at' => now()->addHour(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $amountFields
     */
    private function sendPaidCallback(Transaction $transaction, array $amountFields): TestResponse
    {
        $payload = json_encode(array_merge([
            'reference' => 'T-REF-'.$transaction->invoice_number,
            'merchant_ref' => $transaction->invoice_number,
            'status' => 'PAID',
        ], $amountFields));

        return $this->call('POST', route('tripay.callback'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $payload, self::CALLBACK_KEY),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $payload);
    }
}
