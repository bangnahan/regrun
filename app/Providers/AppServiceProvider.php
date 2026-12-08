<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Limiter bernama untuk login admin. Dipakai sebagai `throttle:admin-login`
        // pada rute, supaya kuncinya bisa dihapus saat login berhasil — sesuatu
        // yang tidak mungkin dilakukan dengan `throttle:5,1` biasa karena kunci
        // internalnya tidak dapat diakses dari luar.
        RateLimiter::for('admin-login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
