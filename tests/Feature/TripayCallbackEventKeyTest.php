<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TripayCallbackEventKeyTest extends TestCase
{
    use RefreshDatabase;

    private const GLOBAL_PRODUCTION_KEY = 'kunci-global-produksi';

    private const EVENT_A_KEY = 'kunci-milik-event-a';

    private Event $eventA;

    private Event $eventB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SystemSetting::set('tripay_mode', 'production', 'tripay');
        SystemSetting::set('tripay_prod_private_key', self::GLOBAL_PRODUCTION_KEY, 'tripay');

        $this->eventA = Event::firstOrFail();
        $this->eventA->update([
            'tripay_merchant_code' => 'T-EVENT-A',
            'tripay_api_key' => 'API-EVENT-A',
            'tripay_private_key' => self::EVENT_A_KEY,
        ]);

        $this->eventB = $this->eventA->replicate();
        $this->eventB->fill([
            'title' => 'Event B',
            'slug' => 'event-b',
            'is_default' => false,
            'custom_domain' => null,
            'tripay_merchant_code' => null,
            'tripay_api_key' => null,
            'tripay_private_key' => null,
        ])->save();

        Http::preventStrayRequests();
        Http::fake([
            'api.mailketing.co.id/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
    }

    public function test_event_key_marks_its_own_event_transaction_as_paid(): void
    {
        $transaction = $this->createUnpaidTransaction($this->eventA, 'INV-20261208-AAAAA');

        $response = $this->sendPaidCallback($transaction, self::EVENT_A_KEY);

        $response->assertOk();
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    public function test_event_key_is_rejected_for_another_event_transaction(): void
    {
        $transaction = $this->createUnpaidTransaction($this->eventB, 'INV-20261208-BBBBB');

        $response = $this->sendPaidCallback($transaction, self::EVENT_A_KEY);

        $response->assertForbidden();
        $this->assertSame('UNPAID', $transaction->fresh()->status);
    }

    public function test_event_key_is_rejected_for_unknown_merchant_ref(): void
    {
        $payload = json_encode(['merchant_ref' => 'INV-TIDAK-ADA', 'status' => 'PAID']);

        $response = $this->postCallback($payload, hash_hmac('sha256', $payload, self::EVENT_A_KEY));

        $response->assertForbidden();
    }

    public function test_global_key_still_marks_any_event_transaction_as_paid(): void
    {
        $transaction = $this->createUnpaidTransaction($this->eventB, 'INV-20261208-CCCCC');

        $response = $this->sendPaidCallback($transaction, self::GLOBAL_PRODUCTION_KEY);

        $response->assertOk();
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    private function createUnpaidTransaction(Event $event, string $invoiceNumber): Transaction
    {
        return Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => $invoiceNumber,
            'tripay_merchant_ref' => 'TRX-'.$invoiceNumber,
            'buyer_name' => 'Pelari',
            'buyer_email' => 'pelari@example.com',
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

    private function sendPaidCallback(Transaction $transaction, string $signingKey): TestResponse
    {
        $payload = json_encode([
            'reference' => 'T-REF-'.$transaction->invoice_number,
            'merchant_ref' => $transaction->invoice_number,
            'status' => 'PAID',
            'total_amount' => 179500,
        ]);

        return $this->postCallback($payload, hash_hmac('sha256', $payload, $signingKey));
    }

    private function postCallback(string $payload, string $signature): TestResponse
    {
        return $this->call('POST', route('tripay.callback'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature,
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $payload);
    }
}
