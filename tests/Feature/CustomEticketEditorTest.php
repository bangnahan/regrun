<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\JerseySize;
use App\Models\Participant;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomEticketEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_view_and_save_custom_eticket_template_and_layout(): void
    {
        $admin = User::first();
        $event = Event::first();

        // 1. View Editor
        $viewResponse = $this->actingAs($admin)->get(route('admin.events.eticket_editor', ['id' => $event->id]));
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('Editor Desain E-Ticket');
        $viewResponse->assertSee('Live Preview');

        // 2. Upload template & save custom layout
        $fakeImage = UploadedFile::fake()->image('eticket-bg.png', 1080, 1350);
        $customLayout = [
            'qr_code' => [
                'enabled' => true,
                'x' => 75.5,
                'y' => 30,
                'size' => 24,
                'bg_white' => false,
            ],
            'full_name' => [
                'enabled' => true,
                'x' => 20,
                'y' => 55,
                'font_size' => 42,
                'color' => '#ffffff',
                'align' => 'left',
                'bold' => true,
            ],
            'jersey' => [
                'enabled' => false,
                'x' => 50,
                'y' => 80,
                'font_size' => 24,
                'color' => '#000000',
                'align' => 'center',
                'bold' => false,
            ],
        ];

        $saveResponse = $this->actingAs($admin)->post(route('admin.events.eticket_editor.save', ['id' => $event->id]), [
            'eticket_template_image' => $fakeImage,
            'eticket_layout_json' => json_encode($customLayout),
        ]);

        $saveResponse->assertSessionHasNoErrors();
        $saveResponse->assertRedirect();

        $event->refresh();
        $this->assertNotNull($event->eticket_template_image);
        $this->assertStringStartsWith('uploads/events/eticket_', $event->eticket_template_image);

        // Clean up uploaded test file from public/uploads/events
        if (file_exists(public_path($event->eticket_template_image))) {
            @unlink(public_path($event->eticket_template_image));
        }

        $resolved = $event->getResolvedEticketLayout();
        $this->assertSame(75.5, (float) $resolved['qr_code']['x']);
        $this->assertSame(24, $resolved['qr_code']['size']);
        $this->assertFalse($resolved['qr_code']['bg_white']);
        $this->assertSame('#ffffff', $resolved['full_name']['color']);
        $this->assertSame('left', $resolved['full_name']['align']);
        $this->assertFalse($resolved['jersey']['enabled']);
    }

    public function test_order_page_renders_download_buttons_only_when_paid_and_template_exists(): void
    {
        $event = Event::first();
        $category = TicketCategory::where('event_id', $event->id)->first();
        $size = JerseySize::where('size_code', 'L')->first();

        $trx = Transaction::create([
            'event_id' => $event->id,
            'invoice_number' => 'INV-ETICKET-001',
            'tripay_merchant_ref' => 'REF-ETICKET-001',
            'buyer_name' => 'Pelari Eticket',
            'buyer_email' => 'eticket@example.com',
            'buyer_phone' => '08123456789',
            'subtotal' => $category->price,
            'fee_amount' => 0,
            'grand_total' => $category->price,
            'status' => 'UNPAID',
        ]);

        Participant::create([
            'transaction_id' => $trx->id,
            'ticket_category_id' => $category->id,
            'jersey_size_id' => $size->id,
            'jersey_type' => 'long',
            'jersey_surcharge' => 20000,
            'ticket_code' => 'TKT-ETK-001',
            'qr_code_hash' => hash('sha256', 'TKT-ETK-001'),
            'bib_number' => '10-0001',
            'full_name' => 'Andi Pratama',
            'identity_number' => '3201010101010011',
            'gender' => 'L',
            'date_of_birth' => '1992-01-01',
            'phone_number' => '08123456789',
            'email' => 'eticket@example.com',
            'blood_type' => 'O',
            'bib_name' => 'ANDI',
            'emergency_contact_name' => 'Kontak',
            'emergency_contact_phone' => '081299990001',
            'emergency_contact_relation' => 'Kerabat',
        ]);

        // 1. UNPAID even with template -> no download buttons
        $event->update(['eticket_template_image' => 'uploads/events/sample-bg.jpg']);
        $unpaidView = $this->get(route('order.show', ['invoice' => $trx->invoice_number]));
        $unpaidView->assertStatus(200);
        $unpaidView->assertDontSee('Download E-Ticket (JPG)');
        $unpaidView->assertDontSee('Download E-Ticket (PDF)');

        // 2. PAID without template -> no download buttons
        $trx->update(['status' => 'PAID', 'paid_at' => now()]);
        $event->update(['eticket_template_image' => null]);
        $paidNoTemplate = $this->get(route('order.show', ['invoice' => $trx->invoice_number]));
        $paidNoTemplate->assertStatus(200);
        $paidNoTemplate->assertDontSee('Download E-Ticket (JPG)');

        // 3. PAID with template -> shows JPG & PDF download buttons and layout JSON
        $event->update(['eticket_template_image' => 'uploads/events/sample-bg.jpg']);
        $paidWithTemplate = $this->get(route('order.show', ['invoice' => $trx->invoice_number]));
        $paidWithTemplate->assertStatus(200);
        $paidWithTemplate->assertSee('Download E-Ticket (JPG)');
        $paidWithTemplate->assertSee('Download E-Ticket (PDF)');
        $paidWithTemplate->assertSee('ETICKET_LAYOUT');
        $paidWithTemplate->assertSee('Size L (Lengan Panjang)');
    }
}
