<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTransactionRefundAndEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_refund_paid_transaction_and_return_quota(): void
    {
        $admin = User::first();
        $event = Event::first();
        $category = TicketCategory::where('event_id', $event->id)->firstOrFail();
        $category->update(['sold_count' => 5, 'reserved_count' => 0]);

        $trx = Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => 'INV-REFUND-001',
            'tripay_merchant_ref' => 'REF-REFUND-001',
            'buyer_name' => 'Pelari Refund',
            'buyer_email' => 'refund@example.com',
            'buyer_phone' => '08123456789',
            'subtotal' => $category->price * 2,
            'fee_amount' => 4500,
            'grand_total' => ($category->price * 2) + 4500,
            'payment_method' => 'QRIS',
            'status' => 'PAID',
            'paid_at' => now(),
        ]);

        TransactionItem::create([
            'transaction_id' => $trx->id,
            'ticket_category_id' => $category->id,
            'quantity' => 2,
            'unit_price' => $category->price,
            'subtotal' => $category->price * 2,
        ]);

        // 1. Refund PAID transaction
        $response = $this->actingAs($admin)->post(route('admin.transactions.refund', ['invoice' => $trx->invoice_number]));
        $response->assertSessionHas('success');

        $trx->refresh();
        $category->refresh();

        $this->assertSame('REFUNDED', $trx->status);
        $this->assertSame(3, $category->sold_count);

        // 2. Order page reflects REFUNDED status
        $orderPage = $this->get(route('order.show', ['invoice' => $trx->invoice_number]));
        $orderPage->assertStatus(200);
        $orderPage->assertSee('Transaksi Telah Di-Refund');

        // 3. Re-refunding already REFUNDED transaction does nothing
        $secondAttempt = $this->actingAs($admin)->post(route('admin.transactions.refund', ['invoice' => $trx->invoice_number]));
        $secondAttempt->assertSessionHas('error');

        $category->refresh();
        $this->assertSame(3, $category->sold_count);
    }

    public function test_admin_can_update_transaction_buyer_details(): void
    {
        $admin = User::first();
        $event = Event::first();

        $trx = Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => 'INV-EDIT-001',
            'tripay_merchant_ref' => 'REF-EDIT-001',
            'buyer_name' => 'Budi Typo',
            'buyer_email' => 'budi.typo@exmaple.com',
            'buyer_phone' => '08120000000',
            'subtotal' => 150000,
            'fee_amount' => 4500,
            'grand_total' => 154500,
            'payment_method' => 'QRIS',
            'status' => 'PAID',
            'paid_at' => now(),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.transactions.update_buyer', ['invoice' => $trx->invoice_number]), [
            'buyer_name' => 'Budi Santoso',
            'buyer_email' => 'budi.santoso@example.com',
            'buyer_phone' => '081299998888',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $trx->refresh();
        $this->assertSame('Budi Santoso', $trx->buyer_name);
        $this->assertSame('budi.santoso@example.com', $trx->buyer_email);
        $this->assertSame('081299998888', $trx->buyer_phone);

        // Ensure admin transactions index page renders cleanly without Blade/500 errors
        $indexResponse = $this->actingAs($admin)->get(route('admin.transactions'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Edit Pembeli');
        $indexResponse->assertSee('Refund');
    }

    public function test_buyer_name_cannot_inject_script_into_edit_buyer_button(): void
    {
        $maliciousName = '&quot;+alert(1)+&quot;';
        Transaction::create([
            'event_id' => Event::firstOrFail()->id,
            'invoice_number' => 'INV-XSS-001',
            'tripay_merchant_ref' => 'REF-XSS-001',
            'buyer_name' => $maliciousName,
            'buyer_email' => 'xss@example.com',
            'buyer_phone' => '08120000000',
            'subtotal' => 150000,
            'fee_amount' => 4500,
            'grand_total' => 154500,
            'payment_method' => 'QRIS',
            'status' => 'PAID',
        ]);

        $response = $this->actingAs(User::firstOrFail())->get(route('admin.transactions'));

        $response->assertOk();
        $found = preg_match("/@click='openEditModal\\((.*?)\\)'/", $response->getContent(), $matches);
        $this->assertSame(1, $found);

        // Browser men-decode entity HTML di atribut sebelum Alpine mengeksekusinya.
        $payload = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5), true);
        $this->assertIsArray($payload);
        $this->assertSame($maliciousName, $payload['name']);
    }
}
