# Catatan Tugas 4 — Sisa Temuan Audit

Hasil akhir di `main`: `~/php/bin/php artisan test` → **101 lulus / 524 assertion**
(86 tes lama tidak diubah dan tetap lulus, ditambah 15 tes baru).

Kelima nomor dikerjakan dan **tidak ada yang dilewati**. Nomor 1–4 di-commit terpisah di `main`. Nomor 5 ada di branch `update-deps` dan **belum di-merge**.
Setiap tes regresi sudah dibuktikan **gagal** pada kode lama, dengan cara mengembalikan berkas aplikasi lewat `git stash` atau `git show HEAD:…`, lalu **lulus** setelah perbaikan dipasang.

Tidak ada perubahan pada `return_url`, `callback_url`, `merchant_ref`, `amount`, atau payload ke Tripay.
Tidak ada migrasi baru, dan kolom `users.role` tidak diubah.

| No | Commit | Berkas aplikasi | Tes baru |
|---|---|---|---|
| 1 | `2722d77` | `AuthController.php` | `AdminLogoutTest` (1) |
| 2 | `06412a2` | `routes/web.php` | `OrderPageThrottleTest` (2) |
| 3 | `f72f5cc` | `TripayService.php` | `TripayCallbackEventKeyTest` (4) |
| 4 | `ecd000d` | `EnsureAdminRole.php` (baru), `routes/web.php` | `EnsureAdminRoleTest` (8) |
| 5 | `54f5ef4` di branch `update-deps` | `composer.lock` | — |

---

## 1. Logout 500

**Diubah:** `app/Http/Controllers/AuthController.php`. `route('admin.login')` diganti `route('login')`.

**Tes:** `tests/Feature/AdminLogoutTest.php`
- `test_logout_redirects_to_login_page_and_ends_session`: POST `/admin/logout` setelah login menghasilkan 302 ke `/admin/login`, sesi berakhir, dan halaman login 200. Di kode lama hasilnya 500 (`Route [admin.login] not defined`).

**Verifikasi manual** (PHP built-in server, DB SQLite sementara di `/tmp`):
1. Login menghasilkan 302 ke dashboard (200).
2. Logout menghasilkan 302 ke `/admin/login` (200).
3. Dashboard setelah logout menghasilkan 302 ke login.

Catatan: `.env` lokal menunjuk `database/database.sqlite` yang belum ada, jadi server lokal biasa (`artisan serve`) selalu 500. Berkas itu tidak saya buat.

**Risiko tersisa:** tidak ada.

## 2. Throttle halaman invoice

**Diubah:** `routes/web.php`. Rute `GET /order/{invoice}` diberi `throttle:30,1,order-show`. Isi `OrderController::show()` tidak disentuh.

**Kenapa ada prefix `order-show`:** `throttle:N,M` tanpa prefix memakai kunci `sha1(domain|IP)`. Kunci itu sama dengan throttle polos lain, yaitu `/register/pay` (20), `simulate-pay` (15), dan callback (60). Tanpa prefix, 20 kali membuka halaman order akan membuat pembeli kena 429 saat membayar. Hal ini dibuktikan oleh tes kedua, yang gagal bila prefix dibuang.

**Tripay tetap aman:** `return_url` dibentuk di `TripayService::createTransaction` sebagai string `{base}/order/{invoice}` atau `route('order.show')`. Throttle tidak mengubah path, nama rute, maupun parameter. Halaman order juga tidak punya polling atau auto-refresh. Satu-satunya `setTimeout` di view hanya untuk label tombol salin.

**Tes:** `tests/Feature/OrderPageThrottleTest.php`
- `test_thirty_first_request_within_a_minute_returns_429_including_guessed_invoices`: permintaan pertama 200, 29 tebakan invoice 404, permintaan ke-31 429 dengan `Retry-After`. Tes ini juga membuktikan bahwa tebakan (404) ikut terhitung.
- `test_order_page_views_do_not_consume_payment_route_quota`: setelah 30 kunjungan halaman order, `/register/pay` tidak 429.

**Risiko tersisa**
- **CGNAT/IP bersama:** banyak operator seluler Indonesia membuat ratusan pelanggan berbagi satu IP. Saat pendaftaran ramai, pembeli yang berbagi IP bisa sesekali kena 429 di halaman order. Pembayaran tetap tercatat lewat callback, tetapi pembeli perlu menunggu sebentar. Bila ini terjadi, naikkan batasnya, misalnya ke 60.
- Untuk pengguna yang sedang login (admin), kuncinya adalah ID user, bukan IP. Ini perilaku bawaan Laravel.
- Enumerasi tetap mungkin, hanya lebih lambat: 30 tebakan/menit/IP. Penyerang dengan banyak IP tetap bisa menebak. Solusi tuntas memerlukan token di URL, yang sengaja tidak dipasang karena Tripay tidak membawanya.

## 3. Callback menerima kunci event mana pun

**Masalahnya nyata.** Ini dibuktikan oleh tes `test_event_key_is_rejected_for_another_event_transaction`. Kondisinya mode produksi dan event A punya kunci sendiri. Di kode lama, transaksi event B menjadi **PAID** (200) dengan signature kunci event A.

**Diubah:** `app/Services/TripayService.php`, `validateCallback()` langkah 3. Langkah ini dulu mencoba kunci semua event. Sekarang langkah 3 mengambil `merchant_ref` dari payload, mencari transaksinya dengan query yang sama dengan `TripayCallbackController` (`invoice_number` atau `tripay_merchant_ref`), dan hanya mencoba kunci milik event transaksi itu. Import `Event` yang tak terpakai dihapus.

**Yang sengaja tidak diubah:**
- Langkah 1 (kunci aktif).
- Langkah 2 (fallback ke kunci mode lain, agar webhook tidak hilang saat mode diganti).
- Signature metode `validateCallback`.
- Controller callback.

**Tes:** `tests/Feature/TripayCallbackEventKeyTest.php`
- Kunci event A untuk transaksi event A: diterima, PAID.
- Kunci event A untuk transaksi event B: 403, tetap UNPAID. *(gagal di kode lama)*
- Kunci event A untuk `merchant_ref` yang tidak ada: 403. *(gagal di kode lama, yang menghasilkan 404)*
- Kunci global produksi untuk transaksi event B: diterima. *(penjaga)*

Tes webhook lama (`SecurityAndProductionTripayTest`, `PaymentStatusTransitionQuotaTest`, `TripayIntegrationTest`, `MultiDomainCloudPanelTest`) tetap lulus.

**Risiko tersisa**
- Kunci **global** (langkah 1 dan 2) tetap sah untuk transaksi event mana pun. Ini disengaja karena itu kunci platform. Termasuk di sini fallback kunci sandbox atau legacy `tripay_private_key` saat mode produksi, yang nilainya pernah tertanam di repo (lihat PERBAIKAN.md #5). **Rotasi kunci sandbox tetap disarankan**, atau kosongkan `tripay_sandbox_private_key` dan `tripay_private_key` di DB produksi bila sudah tidak dipakai.
- Bila kunci event diganti saat masih ada transaksi UNPAID yang dibuat dengan kunci lama, callback-nya akan ditolak. Ini juga terjadi di kode lama.
- Callback masih belum memverifikasi `total_amount` terhadap `grand_total` (temuan lama, di luar cakupan).

## 4. Role tidak dipakai

**Diubah**
- `app/Http/Middleware/EnsureAdminRole.php` (baru): hanya `super_admin` dan `admin` yang lolos. Role lain (`viewer`, kosong, tak dikenal) ditolak 403 (gagal-tertutup).
- `routes/web.php`: grup `/admin` memakai `['auth', EnsureAdminRole::class]`. Rute login/logout di luar grup tidak berubah.

**Kenapa admin yang ada tidak terkunci:** kolom `users.role` sejak migrasi pertama bernilai `string NOT NULL default 'super_admin'`. `role` tidak ada di `$fillable`, dan tidak ada kode yang mengubahnya. Jadi setiap akun yang dibuat lewat aplikasi atau seeder pasti `super_admin`.

**Kenapa `admin` ikut diizinkan:** tes lama `AdminEventHeroImageTest` membuat user dengan `role => 'admin'`, sehingga tes itu gagal bila hanya `super_admin` yang diizinkan. Nilai ini sudah dipakai dan mungkin ada di produksi bila akun pernah dibuat lewat tinker. Menolaknya bisa mengunci pemilik aplikasi.

**Detail teknis:** bila `role` bernilai null di memori (model baru di-insert tidak membawa nilai default kolom), middleware membaca ulang dari DB. Di produksi user selalu dimuat dari DB, jadi ini hanya jaring pengaman.

**Tes:** `tests/Feature/EnsureAdminRoleTest.php`
- `super_admin` dan `admin` membuka dashboard: 200.
- User tanpa role eksplisit (default DB): 200. *(penjaga)*
- `viewer`, `editor`, dan role kosong membuka dashboard: 403. *(gagal di kode lama)*
- `viewer` mencoba mark-paid: 403, transaksi tetap UNPAID. *(gagal di kode lama)*
- Tamu tetap dialihkan ke login. *(penjaga)*

**Verifikasi manual** (DB sementara): `super_admin` mendapat dashboard/settings 200, `viewer` mendapat 403.

**Risiko tersisa**
- **Periksa produksi sebelum deploy:** jalankan `SELECT email, role FROM users;`. Bila ada akun dengan role selain `super_admin`/`admin`, akun itu akan kena 403 setelah deploy.
- Role `viewer` kini **tidak punya akses sama sekali**. Mode baca-saja belum dibuat. Bila diperlukan, middleware bisa diperluas, misalnya `viewer` boleh GET kecuali export CSV.
- User yang ditolak melihat halaman 403 tanpa tombol logout. Mereka masih bisa logout dengan menghapus cookie, atau admin bisa menghapus sesinya.

## 5. Dependensi rentan — branch `update-deps` (belum di-merge)

**Hasil:** `composer audit` turun dari **32 advisory (2 high) menjadi 0**, dengan **8 paket** diperbarui, bukan 43.

| Paket | Dari | Ke |
|---|---|---|
| laravel/framework | v13.34.0 | v13.45.0 |
| laravel/prompts | v0.3.24 | v0.3.28 |
| symfony/http-foundation | v8.1.8 | v8.1.13 |
| symfony/http-kernel | v8.1.8 | v8.1.13 |
| symfony/mailer | v8.1.7 | v8.1.12 |
| symfony/mime | v8.1.7 | v8.1.12 |
| symfony/routing | v8.1.8 | v8.1.12 |
| symfony/yaml | v8.1.9 | v8.1.13 |

**Penyimpangan kecil dari instruksi:** `laravel/prompts` tidak punya advisory, tetapi harus ikut naik. Framework v13.44+ mewajibkan `laravel/prompts ^0.3.25`, sehingga pembaruan yang hanya mencakup 7 paket ber-advisory tidak bisa diselesaikan oleh Composer. `http-foundation` dan `mime` sengaja ditahan di 8.1.x dengan `--with`. Tanpa itu keduanya naik minor ke 8.2.0 dan menarik paket baru `symfony/polyfill-deepclone`. `composer.json` tidak berubah. Hanya `composer.lock` yang berubah.

Perintah yang dipakai:

```bash
composer update laravel/framework symfony/http-foundation symfony/http-kernel \
  symfony/mailer symfony/mime symfony/routing symfony/yaml laravel/prompts \
  --with 'symfony/http-foundation:8.1.*' --with 'symfony/mime:8.1.*'
```

**Verifikasi di branch**
- `php artisan test`: 101 lulus / 524 assertion.
- `php artisan route:list`: 47 rute.
- `php artisan about`: boot normal, Laravel 13.45.0.
- Smoke test manual: halaman publik, login, 6 halaman admin, logout, dan callback tanpa signature (403) semuanya sesuai.

Setelah kembali ke `main`, `composer install` dijalankan agar `vendor/` kembali sesuai lock `main` (Laravel 13.34.0).

**Risiko tersisa**
- Ada 11 rilis patch framework di antara kedua versi. Tes dan smoke test lulus, tetapi alur yang tidak tercakup tes (pengiriman email sungguhan, panggilan API Tripay produksi) belum diuji. **Uji di staging dulu**, terutama satu transaksi Tripay sandbox dari awal sampai callback.
- Saat deploy, jalankan `composer install --no-dev`, lalu `php artisan config:cache`, `route:cache`, dan `view:cache`.

---

## Verifikasi akhir

```bash
~/php/bin/php artisan test   # main: 101 lulus / 524 assertion
git log --oneline -8
```
