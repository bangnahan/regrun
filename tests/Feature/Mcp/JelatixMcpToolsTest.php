<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\JelatixServer;
use App\Mcp\Tools\AturStatusEventTool;
use App\Mcp\Tools\CekPesananTool;
use App\Mcp\Tools\DaftarEventTool;
use App\Mcp\Tools\RingkasanPenjualanTool;
use App\Mcp\Tools\SimpanEventTool;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class JelatixMcpToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Passport::actingAs(User::factory()->create(), ['mcp:use']);
    }

    public function test_daftar_event_lists_seeded_event(): void
    {
        $event = Event::firstOrFail();

        JelatixServer::tool(DaftarEventTool::class, [])
            ->assertOk()
            ->assertSee($event->title);
    }

    public function test_new_event_is_saved_as_draft_not_published(): void
    {
        JelatixServer::tool(SimpanEventTool::class, [
            'title' => 'Event MCP Baru',
            'slug' => 'event-mcp-baru',
            'race_date' => '2027-05-01',
            'race_start_time' => '06:00',
            'venue_name' => 'Lapangan Uji',
        ])->assertOk()->assertSee('DRAF');

        $event = Event::where('slug', 'event-mcp-baru')->firstOrFail();
        $this->assertFalse((bool) $event->is_active, 'Event baru dari MCP harus draf (is_active=false).');
    }

    public function test_atur_status_publishes_an_event(): void
    {
        $event = Event::create([
            'title' => 'Draf Untuk Tayang',
            'slug' => 'draf-tayang',
            'race_date' => '2027-06-01',
            'race_start_time' => '06:00',
            'venue_name' => 'Venue',
            'is_active' => false,
        ]);

        JelatixServer::tool(AturStatusEventTool::class, [
            'event' => $event->slug,
            'status' => 'tayang',
        ])->assertOk()->assertSee('TAYANG');

        $this->assertTrue((bool) $event->fresh()->is_active);
    }

    public function test_simpan_event_rejects_duplicate_slug(): void
    {
        $existing = Event::firstOrFail();

        JelatixServer::tool(SimpanEventTool::class, [
            'title' => 'Bentrok',
            'slug' => $existing->slug,
            'race_date' => '2027-07-01',
            'race_start_time' => '06:00',
            'venue_name' => 'Venue',
        ])->assertHasErrors();
    }

    public function test_ringkasan_penjualan_reports_paid_revenue(): void
    {
        $event = Event::firstOrFail();
        $category = TicketCategory::where('event_id', $event->id)->firstOrFail();
        $trx = Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => 'INV-MCP-001',
            'tripay_merchant_ref' => 'TRX-MCP-001',
            'buyer_name' => 'Pembeli', 'buyer_email' => 'b@example.com', 'buyer_phone' => '0800',
            'subtotal' => 150000, 'fee_amount' => 4500, 'grand_total' => 154500,
            'status' => 'PAID', 'paid_at' => now(),
        ]);
        TransactionItem::create([
            'transaction_id' => $trx->id, 'ticket_category_id' => $category->id,
            'quantity' => 1, 'unit_price' => 150000, 'subtotal' => 150000,
        ]);

        JelatixServer::tool(RingkasanPenjualanTool::class, ['event' => (string) $event->id])
            ->assertOk()
            ->assertSee('150.000');
    }

    public function test_cek_pesanan_requires_invoice(): void
    {
        JelatixServer::tool(CekPesananTool::class, [])->assertHasErrors();
    }

    public function test_cek_pesanan_not_found_returns_error(): void
    {
        JelatixServer::tool(CekPesananTool::class, ['invoice' => 'INV-TIDAK-ADA'])
            ->assertHasErrors();
    }
}
