<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hanya role yang dikenal sebagai admin penuh boleh masuk panel /admin.
 *
 * Gagal-tertutup: role lain (termasuk 'viewer', kosong, atau tak dikenal) ditolak 403.
 * Kolom users.role bernilai bawaan 'super_admin' dan tidak pernah diubah oleh aplikasi,
 * jadi akun admin yang sudah ada tetap bisa masuk. 'admin' ikut diizinkan karena nilai
 * itu sudah dipakai (tes lama) dan mungkin ada di data produksi; menolaknya bisa
 * mengunci pemilik aplikasi.
 */
class EnsureAdminRole
{
    /**
     * @var list<string>
     */
    public const ALLOWED_ROLES = ['super_admin', 'admin'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Model yang baru di-insert tidak membawa nilai bawaan kolom; baca dari DB bila kosong.
        $role = $user?->role ?? $user?->fresh()?->role;

        if (! in_array($role, self::ALLOWED_ROLES, true)) {
            abort(403, 'Akun Anda tidak memiliki akses ke panel admin.');
        }

        return $next($request);
    }
}
