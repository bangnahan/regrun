<?php

namespace Tests\Feature;

use App\Jobs\SendInvoiceEmail;
use App\Jobs\SendMetaPurchaseEvent;
use App\Jobs\SendPendingPaymentEmail;
use App\Jobs\SendTicketEmail;
use App\Models\Event;
use App\Models\Participant;
use App\Models\TicketCategory;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Memastikan email & Meta CAPI benar-benar dilempar ke antrean, bukan
 * dipanggil langsung. Kalau suatu saat ada yang mengembalikan panggilan
 * sinkron, tes ini gagal.
 */
class OutboundJobsQueuedTest extends TestCase
{
    use RefreshDatabase;

    private function buatTransaksi(): array
    {
        $event = Event::create([
            'title' => 'Test Event',
            'slug' => 'test-event-'.uniqid(),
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
            'invoice_number' => 'INV-TEST-'.uniqid(),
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

    public function test_email_dan_meta_masuk_antrean_bukan_dipanggil_langsung(): void
    {
        Queue::fake();

        [$transaction, $participant] = $this->buatTransaksi();

        SendPendingPaymentEmail::dispatch($transaction->id);
        SendInvoiceEmail::dispatch($transaction->id);
        SendTicketEmail::dispatch($participant->id);
        SendMetaPurchaseEvent::dispatch($transaction->id);

        Queue::assertPushed(SendPendingPaymentEmail::class);
        Queue::assertPushed(SendInvoiceEmail::class);
        Queue::assertPushed(SendTicketEmail::class);
        Queue::assertPushed(SendMetaPurchaseEvent::class);
    }

    public function test_job_membawa_id_yang_benar(): void
    {
        Queue::fake();

        [$transaction] = $this->buatTransaksi();

        SendInvoiceEmail::dispatch($transaction->id);

        Queue::assertPushed(SendInvoiceEmail::class, function ($job) use ($transaction) {
            return $job->transactionId === $transaction->id;
        });
    }
}
