{{-- Halaman mandiri: sengaja tanpa @vite, karena public/build tidak ada di server produksi. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Izinkan Akses - {{ config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; background: #f1f5f9; color: #0f172a; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { width: 100%; max-width: 440px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; }
        h1 { margin: 0 0 8px; font-size: 22px; line-height: 1.3; overflow-wrap: anywhere; }
        p { margin: 0 0 16px; color: #475569; }
        dl { margin: 0 0 16px; padding: 12px 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; }
        dt { font-size: 13px; color: #64748b; }
        dd { margin: 0 0 8px; font-weight: 600; overflow-wrap: anywhere; }
        dd:last-child { margin-bottom: 0; }
        ul { margin: 0 0 16px; padding-left: 20px; color: #334155; }
        .warning { padding: 12px 16px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; color: #78350f; font-size: 14px; }
        .actions { display: flex; gap: 12px; }
        form { flex: 1; }
        button { width: 100%; min-height: 44px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #0f172a; font: inherit; font-weight: 600; cursor: pointer; }
        button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        button:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>Izinkan {{ $client->name }} mengakses {{ config('app.name') }}?</h1>
    <p>Aplikasi ini akan bertindak atas nama akun admin Anda.</p>

    <dl>
        <dt>Masuk sebagai</dt>
        <dd>{{ $user->email }}</dd>
        <dt>Setelah disetujui, akses dikirim ke</dt>
        <dd>{{ parse_url((string) $request->query('redirect_uri', $client->redirect_uris[0] ?? ''), PHP_URL_HOST) ?: '-' }}</dd>
    </dl>

    <ul>
        <li>Melihat event, laporan penjualan, dan rekap jersey</li>
        <li>Melihat pesanan, termasuk nama, email, dan nomor HP pembeli</li>
        <li>Membuat dan mengubah event serta kategori tiket, dan menayangkan event</li>
    </ul>

    <p class="warning">Setujui hanya jika Anda sendiri yang baru saja memulai koneksi ini.</p>

    <div class="actions">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Tolak</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="primary">Izinkan</button>
        </form>
    </div>
</main>
</body>
</html>
