<?php

namespace App\Http\Controllers;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    /**
     * Jumlah login gagal yang diizinkan per email+IP dalam satu jendela.
     */
    public const LOGIN_MAX_ATTEMPTS = 5;

    public const LOGIN_DECAY_SECONDS = 60;

    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    /**
     * Throttle login dikelola di sini, bukan lewat middleware `throttle:`.
     *
     * Kenapa: middleware menyimpan hitungan dengan kunci internal
     * (`md5(nama.kunci)` atau `nama:kunci`, tergantung flag `shouldHashKeys`),
     * jadi listener yang ingin mereset harus meniru detail itu dan diam-diam
     * rusak bila Laravel mengubahnya. Di sini kunci dibuat sendiri dan hanya
     * memakai API publik RateLimiter (hit/tooManyAttempts/clear) — pola yang
     * sama dengan starter kit resmi Laravel. Bonusnya, hanya kegagalan yang
     * dihitung, sehingga login berhasil tidak memakan jatah.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $throttleKey = self::loginThrottleKey($credentials['email'], (string) $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::LOGIN_MAX_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($throttleKey);

            throw new ThrottleRequestsException(
                "Terlalu banyak percobaan login. Coba lagi dalam {$retryAfter} detik.",
                null,
                ['Retry-After' => $retryAfter],
            );
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return redirect()->intended(route('admin.dashboard'));
        }

        RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    public static function loginThrottleKey(string $email, string $ip): string
    {
        return 'admin-login|'.mb_strtolower($email).'|'.$ip;
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
