<?php

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\MailketingService;
use Illuminate\Support\Facades\Log;

/**
 * Kirim invoice / bukti pembayaran di latar belakang.
 *
 * Dulu ditunggu di dalam request, termasuk di callback Tripay — padahal
 * callback harus dibalas cepat supaya Tripay tidak mengulang pengiriman.
 */
class SendInvoiceEmail extends OutboundJob
{
    public function __construct(public int $transactionId) {}

    protected function label(): string
    {
        return 'Email invoice/lunas';
    }

    protected function reference(): string
    {
        return 'invoice:'.$this->transactionId;
    }

    public function handle(MailketingService $mailketing): void
    {
        $transaction = Transaction::with(['items.ticketCategory', 'participants.jerseySize', 'event'])
            ->find($this->transactionId);

        if (! $transaction) {
            Log::warning("SendInvoiceEmail: transaksi {$this->transactionId} tidak ditemukan");

            return;
        }

        $ok = $mailketing->sendInvoiceEmail($transaction);

        if (! $ok) {
            throw new \RuntimeException("Invoice gagal dikirim untuk {$transaction->invoice_number}");
        }
    }
}
