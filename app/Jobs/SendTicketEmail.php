<?php

namespace App\Jobs;

use App\Models\Participant;
use App\Services\MailketingService;
use Illuminate\Support\Facades\Log;

/**
 * Kirim e-ticket peserta di latar belakang.
 *
 * Dipakai setelah pembayaran terkonfirmasi (callback Tripay, admin manual,
 * maupun order gratis). Dulu ditunggu di dalam request.
 */
class SendTicketEmail extends OutboundJob
{
    public function __construct(public int $participantId) {}

    protected function label(): string
    {
        return 'E-ticket peserta';
    }

    protected function reference(): string
    {
        return 'peserta:'.$this->participantId;
    }

    public function handle(MailketingService $mailketing): void
    {
        $participant = Participant::with(['transaction.event', 'ticketCategory'])
            ->find($this->participantId);

        if (! $participant) {
            Log::warning("SendTicketEmail: peserta {$this->participantId} tidak ditemukan");

            return;
        }

        $ok = $mailketing->sendTicketEmail($participant);

        if (! $ok) {
            throw new \RuntimeException("E-ticket gagal dikirim ke peserta {$participant->id}");
        }
    }
}
