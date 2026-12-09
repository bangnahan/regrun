<?php

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\MetaCapiService;
use Illuminate\Support\Facades\Log;

/**
 * Kirim event Purchase ke Meta Conversions API di latar belakang.
 *
 * Sebelumnya ditunggu di dalam request dengan timeout 10 detik. Kalau Meta
 * lambat, pendaftar ikut menunggu padahal pencatatan iklan tidak mendesak.
 */
class SendMetaPurchaseEvent extends OutboundJob
{
    public function __construct(public int $transactionId) {}

    protected function label(): string
    {
        return 'Meta CAPI Purchase';
    }

    protected function reference(): string
    {
        return 'invoice:'.$this->transactionId;
    }

    public function handle(MetaCapiService $metaCapi): void
    {
        $transaction = Transaction::with(['items.ticketCategory', 'participants'])
            ->find($this->transactionId);

        if (! $transaction) {
            Log::warning("SendMetaPurchaseEvent: transaksi {$this->transactionId} tidak ditemukan");

            return;
        }

        $ok = $metaCapi->sendPurchaseEvent($transaction);

        if (! $ok) {
            throw new \RuntimeException("Meta CAPI Purchase gagal untuk {$transaction->invoice_number}");
        }
    }
}
