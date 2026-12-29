<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentStatusTransitionQuotaTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK_KEY = 'kunci-callback-uji';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SystemSetting::set('tripay_mode', 'sandbox', 'tripay');
        SystemSetting::set('tripay_sandbox_private_key', self::CALLBACK_KEY, 'tripay');
    }

    public function test_late_paid_callback_after_expired_does_not_release_reservation_twice(): void
    {
        $this->fakeOutboundServices();
        [$transaction, $category] = $this->createUnpaidTransactionHoldingTwoTickets();

        $this->sendCallback($transaction, 'EXPIRED')->assertOk();
        $this->sendCallback($transaction, 'PAID')->assertOk();

        $category->refresh();
        $this->assertSame('PAID', $transaction->fresh()->status);
        $this->assertSame(0, $category->reserved_count);
        $this->assertSame(2, $category->sold_count);
    }

    public function test_paid_then_expired_then_paid_callbacks_count_the_sale_once(): void
    {
        $this->fakeOutboundServices();
        [$transaction, $category] = $this->createUnpaidTransactionHoldingTwoTickets();

        $this->sendCallback($transaction, 'PAID')->assertOk();
        $this->sendCallback($transaction, 'EXPIRED')->assertOk();
        $this->sendCallback($transaction, 'PAID')->assertOk();

        $category->refresh();
        $this->assertSame('PAID', $transaction->fresh()->status);
        $this->assertSame(0, $category->reserved_count);
        $this->assertSame(2, $category->sold_count);
    }

    public function test_admin_mark_paid_on_failed_transaction_does_not_release_reservation_twice(): void
    {
        $this->fakeOutboundServices();
        [$transaction, $category] = $this->createUnpaidTransactionHoldingTwoTickets();
        $this->sendCallback($transaction, 'FAILED')->assertOk();

        $response = $this->actingAs(User::firstOrFail())
            ->post(route('admin.transactions.mark_paid', ['invoice' => $transaction->invoice_number]));

        $response->assertRedirect();
        $category->refresh();
        $this->assertSame('PAID', $transaction->fresh()->status);
        $this->assertSame(0, $category->reserved_count);
        $this->assertSame(2, $category->sold_count);
    }

    public function test_repeated_paid_callback_after_refund_keeps_transaction_refunded(): void
    {
        $this->fakeOutboundServices();
        [$transaction, $category] = $this->createUnpaidTransactionHoldingTwoTickets();
        $this->sendCallback($transaction, 'PAID')->assertOk();
        $this->assertTrue($transaction->fresh()->markAsRefunded());

        $this->sendCallback($transaction, 'PAID')->assertOk()->assertJson(['success' => true]);

        $category->refresh();
        $this->assertSame('REFUNDED', $transaction->fresh()->status);
        $this->assertSame(0, $category->reserved_count);
        $this->assertSame(0, $category->sold_count);
    }

    public function test_admin_mark_paid_on_refunded_transaction_reports_error(): void
    {
        $this->fakeOutboundServices();
        [$transaction] = $this->createUnpaidTransactionHoldingTwoTickets();
        $transaction->update(['status' => 'REFUNDED']);

        $response = $this->actingAs(User::firstOrFail())
            ->post(route('admin.transactions.mark_paid', ['invoice' => $transaction->invoice_number]));

        $response->assertSessionHas('error');
        $response->assertSessionMissing('success');
        $this->assertSame('REFUNDED', $transaction->fresh()->status);
    }

    /**
     * @return array{0: Transaction, 1: TicketCategory}
     */
    private function createUnpaidTransactionHoldingTwoTickets(): array
    {
        $event = Event::firstOrFail();
        $category = TicketCategory::where('event_id', $event->id)->firstOrFail();
        $category->update(['reserved_count' => 2, 'sold_count' => 0]);

        $transaction = Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => 'INV-TRANSISI-01',
            'tripay_merchant_ref' => 'TRX-TRANSISI-01',
            'buyer_name' => 'Pelari Terlambat',
            'buyer_email' => 'terlambat@example.com',
            'buyer_phone' => '081234567890',
            'subtotal' => 290000,
            'fee_amount' => 4500,
            'grand_total' => 294500,
            'payment_method' => 'QRIS',
            'payment_channel_code' => 'QRIS',
            'status' => 'UNPAID',
            'expires_at' => now()->addHour(),
        ]);
        TransactionItem::create([
            'transaction_id' => $transaction->id,
            'ticket_category_id' => $category->id,
            'quantity' => 2,
            'unit_price' => 145000,
            'subtotal' => 290000,
        ]);

        return [$transaction, $category];
    }

    private function sendCallback(Transaction $transaction, string $status): TestResponse
    {
        $payload = json_encode([
            'merchant_ref' => $transaction->invoice_number,
            'reference' => 'T-REF-TRANSISI',
            'status' => $status,
            'total_amount' => 294500,
        ]);

        return $this->call('POST', route('tripay.callback'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $payload, self::CALLBACK_KEY),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $payload);
    }

    private function fakeOutboundServices(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.mailketing.co.id/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
    }
}
