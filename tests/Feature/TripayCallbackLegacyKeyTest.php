<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TripayCallbackLegacyKeyTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY_REPO_KEY = 'yNQJm-Ozybz-wRDDa-ncqiY-PZ280';

    private const PRODUCTION_KEY = 'kunci-produksi-asli';

    private const EVENT_KEY = 'kunci-milik-event';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Http::preventStrayRequests();
        Http::fake([
            'api.mailketing.co.id/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
    }

    public function test_production_rejects_callback_signed_with_legacy_key_stored_in_settings(): void
    {
        SystemSetting::set('tripay_mode', 'production', 'tripay');
        SystemSetting::set('tripay_prod_private_key', self::PRODUCTION_KEY, 'tripay');
        SystemSetting::set('tripay_private_key', self::LEGACY_REPO_KEY, 'tripay');
        SystemSetting::set('tripay_sandbox_private_key', self::LEGACY_REPO_KEY, 'tripay');
        $transaction = $this->createUnpaidTransaction(Event::firstOrFail(), 'INV-20261208-LEGACY');

        $response = $this->sendPaidCallback($transaction, self::LEGACY_REPO_KEY);

        $response->assertForbidden();
        $this->assertSame('UNPAID', $transaction->fresh()->status);
    }

    public function test_sandbox_still_accepts_callback_signed_with_production_key(): void
    {
        SystemSetting::set('tripay_mode', 'sandbox', 'tripay');
        SystemSetting::set('tripay_prod_private_key', self::PRODUCTION_KEY, 'tripay');
        $transaction = $this->createUnpaidTransaction(Event::firstOrFail(), 'INV-20261208-SWITCH');

        $response = $this->sendPaidCallback($transaction, self::PRODUCTION_KEY);

        $response->assertOk();
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    public function test_event_key_is_accepted_when_global_sandbox_key_is_empty(): void
    {
        config(['services.tripay.sandbox_private_key' => null]);
        SystemSetting::set('tripay_mode', 'sandbox', 'tripay');
        SystemSetting::set('tripay_sandbox_private_key', '', 'tripay');
        SystemSetting::set('tripay_private_key', '', 'tripay');
        $event = Event::firstOrFail();
        $event->update([
            'tripay_merchant_code' => 'T-EVENT',
            'tripay_api_key' => 'API-EVENT',
            'tripay_private_key' => self::EVENT_KEY,
        ]);
        $transaction = $this->createUnpaidTransaction($event, 'INV-20261208-EVENT');

        $response = $this->sendPaidCallback($transaction, self::EVENT_KEY);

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

        return $this->call('POST', route('tripay.callback'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $payload, $signingKey),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $payload);
    }
}
