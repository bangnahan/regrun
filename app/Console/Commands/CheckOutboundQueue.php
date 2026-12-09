<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Periksa kesehatan antrean outbound (email & Meta CAPI).
 *
 * Dipanggil dari scheduler tiap 10 menit. Kalau ada job menumpuk atau
 * ada yang gagal permanen, catat sebagai CRITICAL di log supaya kelihatan
 * — bukan diam-diam tidak terkirim.
 */
class CheckOutboundQueue extends Command
{
    protected $signature = 'queue:check-outbound
                            {--warn-age=600 : Umur job tertua (detik) yang dianggap menumpuk}
                            {--fail : Keluar dengan kode 1 bila ada masalah}';

    protected $description = 'Periksa job email/Meta yang menumpuk atau gagal permanen';

    public function handle(): int
    {
        $warnAge = (int) $this->option('warn-age');
        $problems = [];

        $pending = DB::table('jobs')->count();
        $failed = DB::table('failed_jobs')->count();

        $oldest = DB::table('jobs')->min('available_at');
        $oldestAge = $oldest ? now()->timestamp - (int) $oldest : 0;

        if ($pending > 0 && $oldestAge > $warnAge) {
            $problems[] = "{$pending} job menumpuk, tertua {$oldestAge} detik — worker queue mungkin mati";
        }

        if ($failed > 0) {
            $problems[] = "{$failed} job gagal permanen di failed_jobs — email/Meta tidak terkirim, perlu dikirim ulang manual";
        }

        if ($problems) {
            foreach ($problems as $p) {
                $this->error('  '.$p);
                Log::critical('[ANTREAN OUTBOUND] '.$p);
            }

            return $this->option('fail') ? self::FAILURE : self::SUCCESS;
        }

        $this->info("  antrean sehat: {$pending} menunggu, {$failed} gagal");

        return self::SUCCESS;
    }
}
