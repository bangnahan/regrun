<?php

namespace App\Http\Controllers;

use App\Models\PaymentLog;
use App\Models\Transaction;
use App\Services\MailketingService;
use App\Services\MetaCapiService;
use App\Services\TripayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TripayCallbackController extends Controller
{
    protected TripayService $tripayService;

    protected MailketingService $mailketingService;

    protected MetaCapiService $metaCapiService;

    public function __construct(TripayService $tripayService, MailketingService $mailketingService, MetaCapiService $metaCapiService)
    {
        $this->tripayService = $tripayService;
        $this->mailketingService = $mailketingService;
        $this->metaCapiService = $metaCapiService;
    }

    /**
     * Handle incoming webhook notification from Tripay
     */
    public function handle(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signature = $request->header('X-Callback-Signature');
        $event = $request->header('X-Callback-Event');

        // Log raw webhook
        PaymentLog::create([
            'event_type' => 'webhook_received',
            'signature' => $signature,
            'raw_payload' => json_decode($rawPayload, true),
            'http_status' => '200',
            'ip_address' => $request->ip(),
        ]);

        // 1. Verify HMAC Signature
        if (! $this->tripayService->validateCallback($rawPayload, $signature)) {
            Log::warning('Tripay Webhook invalid signature from IP: '.$request->ip());

            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        $data = json_decode($rawPayload, true);
        if (! $data || empty($data['merchant_ref'])) {
            return response()->json(['success' => false, 'message' => 'Invalid payload format'], 400);
        }

        // Find transaction
        $transaction = Transaction::where('invoice_number', $data['merchant_ref'])
            ->orWhere('tripay_merchant_ref', $data['merchant_ref'])
            ->first();

        if (! $transaction) {
            return response()->json(['success' => false, 'message' => 'Transaction not found'], 404);
        }

        $status = strtoupper($data['status'] ?? '');

        // Handle PAID status
        if ($status === 'PAID') {
            if (! $this->paidAmountMatches($transaction, $data)) {
                return response()->json(['success' => false, 'message' => 'Amount mismatch']);
            }

            $justPaid = $transaction->markAsPaid([
                'tripay_reference' => $data['reference'] ?? $transaction->tripay_reference,
            ]);

            if ($justPaid) {
                // Generate BIB numbers if auto_generate_bib is enabled
                $shouldAutoGenerate = $transaction->event?->auto_generate_bib ?? true;
                if ($shouldAutoGenerate) {
                    foreach ($transaction->participants as $p) {
                        if (! $p->bib_number) {
                            $codePrefix = substr($p->ticketCategory->code, 0, 2);
                            $p->update([
                                'bib_number' => $codePrefix.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT),
                            ]);
                        }
                    }
                }

                // Send emails via Mailketing
                try {
                    $this->mailketingService->sendInvoiceEmail($transaction);
                    foreach ($transaction->participants as $participant) {
                        $this->mailketingService->sendTicketEmail($participant);
                    }
                } catch (\Throwable $e) {
                    Log::error('Mailketing webhook trigger error: '.$e->getMessage());
                }

                // Dispatch Meta CAPI Purchase event
                try {
                    $this->metaCapiService->sendPurchaseEvent($transaction);
                } catch (\Throwable $e) {
                    Log::error('Meta CAPI purchase webhook trigger error: '.$e->getMessage());
                }
            }
        } elseif (in_array($status, ['EXPIRED', 'FAILED'])) {
            $transaction->releaseReservation($status);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Cocokkan total_amount callback dengan grand_total transaksi.
     *
     * grand_total disimpan dari `amount` respons Tripay saat transaksi dibuat
     * (subtotal + biaya pelanggan), angka yang sama dengan total_amount di callback.
     * Keduanya dibandingkan dalam sen sebagai integer: grand_total bertipe decimal
     * string ("204250.00") sedangkan total_amount integer rupiah.
     * Callback tanpa total_amount tetap diterima agar payload lama tidak gagal.
     *
     * @param  array<string, mixed>  $payload
     */
    private function paidAmountMatches(Transaction $transaction, array $payload): bool
    {
        $context = [
            'invoice' => $transaction->invoice_number,
            'expected_amount' => $transaction->grand_total,
        ];

        if (! array_key_exists('total_amount', $payload) || $payload['total_amount'] === null) {
            Log::warning('Tripay callback PAID tanpa total_amount, nominal tidak bisa diverifikasi.', $context);

            return true;
        }

        $receivedAmount = $payload['total_amount'];
        $context['received_amount'] = $receivedAmount;

        if (! is_numeric($receivedAmount)
            || $this->toCents($receivedAmount) !== $this->toCents($transaction->grand_total)) {
            Log::warning('Tripay callback PAID ditolak: nominal tidak cocok dengan grand_total.', $context);

            return false;
        }

        return true;
    }

    private function toCents(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
