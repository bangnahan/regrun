<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Job dasar untuk pengiriman email & event Meta.
 *
 * Kenapa ada kelas ini: kalau job gagal 3×, antrean membuangnya ke
 * failed_jobs dan email tidak pernah terkirim — pendaftar tidak tahu apa-apa.
 * Di sini kegagalan terakhir dicatat dengan jelas (invoice + jenis email)
 * supaya bisa dicari dan dikirim ulang manual.
 */
abstract class OutboundJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Jeda makin panjang: 30s, 2m, 10m, 30m. */
    public array $backoff = [30, 120, 600, 1800];

    public int $timeout = 45;

    /** Jangan hapus job saat model hilang — cukup lewati. */
    public bool $deleteWhenMissingModels = true;

    /** Label untuk log, diisi kelas turunan. */
    abstract protected function label(): string;

    /** Kunci unik untuk log (mis. nomor invoice). */
    abstract protected function reference(): string;

    /**
     * Dipanggil otomatis oleh antrean setelah percobaan terakhir gagal.
     * Di sini kita catat supaya tidak hilang diam-diam.
     */
    public function failed(?\Throwable $e): void
    {
        Log::error(sprintf(
            '[OUTBOUND GAGAL PERMANEN] %s | %s | %s',
            $this->label(),
            $this->reference(),
            $e?->getMessage() ?? 'tanpa pesan'
        ), [
            'job' => static::class,
            'reference' => $this->reference(),
            'exception' => $e,
        ]);
    }
}
