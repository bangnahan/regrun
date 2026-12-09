<?php

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\MailketingService;
use Illuminate\Support\Facades\Log;

/**
 * Kirim email "menunggu pembayaran" di latar belakang.
 *
 * Sebelumnya panggilan ini ditunggu di dalam request /register/pay dengan
 * timeout 20 detik. Satu Mailketing yang lambat menahan satu worker PHP
 * selama itu, dan pendaftar berikutnya ikut mengantre.
 */
class SendPendingPaymentEmail extends OutboundJob
{
    /** Jeda antar percobaan (detik): 30, lalu 120. */
    public function __construct(public int $transactionId) {}

    protected function label(): string
    {
        return 'Email pending payment';
    }

    protected function reference(): string
    {
        return 'invoice:'.$this->transactionId;
    }

    public function handle(MailketingService $mailketing): void
    {
        $transaction = Transaction::with(['items.ticketCategory', 'participants'])
            ->find($this->transactionId);

        if (! $transaction) {
            Log::warning("SendPendingPaymentEmail: transaksi {$this->transactionId} tidak ditemukan");

            return;
        }

        $ok = $mailketing->sendPendingPaymentEmail($transaction);

        if (! $ok) {
            // Lempar lagi supaya antrean mencoba ulang, bukan menelan kegagalan.
            throw new \RuntimeException("Email pending payment gagal untuk {$transaction->invoice_number}");
        }
    }
}
