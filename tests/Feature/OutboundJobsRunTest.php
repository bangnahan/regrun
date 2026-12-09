<?php

namespace Tests\Feature;

use App\Jobs\SendInvoiceEmail;
use App\Jobs\SendTicketEmail;
use App\Models\Event;
use App\Models\Participant;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Services\MailketingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Uji ujung-ke-ujung: job benar-benar memanggil MailketingService saat
 * dijalankan worker (bukan hanya masuk antrean).
 *
 * Kalau suatu saat handle() berhenti memanggil service, tes ini gagal.
 */
class OutboundJobsRunTest extends TestCase
{
    use RefreshDatabase;

    private function buatData(): array
    {
        $event = Event::create([
            'title' => 'Test Event',
            'slug' => 'test-'.uniqid(),
            'venue_name' => 'Danau Lestari',
            'race_date' => '2026-12-27',
            'is_active' => true,
        ]);

        $category = TicketCategory::create([
            'event_id' => $event->id,
            'name' => '10K',
            'code' => '10K',
            'price' => 100000,
            'quota' => 100,
            'sold_count' => 0,
            'reserved_count' => 0,
            'is_active' => true,
        ]);

        $transaction = Transaction::create([
            'invoice_number' => 'INV-'.uniqid(),
            'tripay_merchant_ref' => 'M'.uniqid(),
            'event_id' => $event->id,
            'buyer_name' => 'Test',
            'buyer_email' => 'test@example.test',
            'buyer_phone' => '081200000000',
            'subtotal' => 100000,
            'status' => 'PENDING',
            'payment_method' => 'BRIVA',
        ]);

        $participant = Participant::create([
            'transaction_id' => $transaction->id,
            'event_id' => $event->id,
            'ticket_category_id' => $category->id,
            'full_name' => 'Pelari Test',
            'identity_number' => '1471000000000001',
            'gender' => 'L',
            'date_of_birth' => '1995-01-01',
            'phone_number' => '081200000001',
            'email' => 'pelari@example.test',
            'bib_name' => 'TEST',
            'bib_number' => 'T001',
            'ticket_code' => 'TCK-'.uniqid(),
            'qr_code_hash' => hash('sha256', uniqid('qr', true)),
            'blood_type' => 'O',
            'emergency_contact_name' => 'Darurat',
            'emergency_contact_phone' => '081200000002',
            'emergency_contact_relation' => 'Keluarga',
        ]);

        return [$transaction, $participant];
    }

    public function test_job_invoice_benar_benar_memanggil_mailketing(): void
    {
        [$transaction] = $this->buatData();

        $this->mock(MailketingService::class, function ($mock) {
            $mock->shouldReceive('sendInvoiceEmail')->once()->andReturn(true);
        });

        (new SendInvoiceEmail($transaction->id))->handle(app(MailketingService::class));
    }

    public function test_job_tiket_benar_benar_memanggil_mailketing(): void
    {
        [, $participant] = $this->buatData();

        $this->mock(MailketingService::class, function ($mock) {
            $mock->shouldReceive('sendTicketEmail')->once()->andReturn(true);
        });

        (new SendTicketEmail($participant->id))->handle(app(MailketingService::class));
    }

    public function test_job_melempar_galat_saat_pengiriman_gagal_agar_diulang(): void
    {
        [$transaction] = $this->buatData();

        $this->mock(MailketingService::class, function ($mock) {
            $mock->shouldReceive('sendInvoiceEmail')->once()->andReturn(false);
        });

        $this->expectException(\RuntimeException::class);

        (new SendInvoiceEmail($transaction->id))->handle(app(MailketingService::class));
    }
}
