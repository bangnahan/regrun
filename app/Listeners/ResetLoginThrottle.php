<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Mengosongkan penghitung throttle login admin setelah login berhasil.
 *
 * Kenapa perlu: limiter `admin-login` hanya bertambah saat permintaan masuk.
 * Tanpa reset, admin yang salah ketik empat kali lalu berhasil akan tetap
 * terkunci pada percobaan berikutnya dalam menit yang sama. Menghapus kunci
 * saat login berhasil membuat hitungan mulai dari nol.
 *
 * Kunci harus persis sama dengan yang dipakai AppServiceProvider:
 *   mb_strtolower(email) . '|' . ip
 */
class ResetLoginThrottle
{
    public function handle(Login $event): void
    {
        $email = mb_strtolower((string) ($event->user->email ?? ''));
        if ($email === '') {
            return;
        }

        RateLimiter::clear($email.'|'.request()->ip());
    }
}
