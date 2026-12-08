# Perbaikan Temuan Audit Tahap 2 — regrun

Hasil akhir: `~/php/bin/php artisan test` → **86 lulus / 440 assertion** (63 tes lama tidak diubah dan tetap lulus, ditambah 23 tes baru).

Setiap tes regresi sudah dibuktikan **gagal** pada kode lama dengan cara mengembalikan berkas aplikasi terkait lewat `git stash`, lalu **lulus** setelah perbaikan dipasang. Tes yang tetap lulus di kode lama ditandai *(penjaga)*. Tes jenis ini memastikan perilaku yang benar tidak ikut rusak.

Alur Tripay yang diminta tetap utuh: `return_url`, `callback_url`, dan format `merchant_ref` (`TRX-{time}-{4 acak}`) tidak diubah. Pemilihan mode dan kunci API untuk pembayaran sungguhan (`TripayService::isSandbox()`) juga tidak diubah. Alasannya ada di #6.

---

## 1. Batas jumlah tiket per pesanan (tinggi)

**Diubah**
- `app/Http/Controllers/RegistrationController.php`
  - Konstanta `MAX_TICKETS_PER_ORDER = 10`.
  - Langkah 1→2 (`stepParticipants`) memvalidasi `tickets.*` dengan aturan `integer|min:0|max:10` dan menolak bila total semua kategori lebih dari 10. Dua pemeriksaan ini perlu karena batas per kategori saja bisa diakali dengan memecah pesanan ke beberapa kategori.
  - `processPayment` memeriksa ulang total dari sesi tepat sebelum kuota dipakai. Kalau lebih dari 10, sesi pendaftaran dihapus dan pengguna dikembalikan ke awal. Pemeriksaan ini menutup sesi lama yang dibuat sebelum batas berlaku.
- `resources/views/registration/step1_tickets.blade.php`: stepper UI ikut membatasi total 10. Ini hanya untuk kenyamanan pengguna; penegakannya tetap di server.

**Pesan penolakan:** "Maksimal 10 tiket per pesanan." (per kategori) atau "Maksimal 10 tiket per pesanan. Anda memilih 30 tiket." (total).

**Tes:** `tests/Feature/TicketOrderLimitTest.php`
- `test_rejects_one_hundred_tickets_in_a_single_category`: 100 tiket ditolak dan sesi tidak terisi.
- `test_rejects_total_above_limit_split_across_categories`: 3 × 10 tiket ditolak.
- `test_payment_step_rejects_oversized_order_left_in_session`: sesi berisi 100 tiket ditolak di langkah bayar, tidak ada transaksi, `sold_count` tetap 0.
- `test_accepts_ten_tickets_and_registers_all_participants` *(penjaga)*: 10 tiket di event gratis diterima sampai PAID, dengan 10 peserta dan `sold_count = 10`.

**Risiko tersisa**
- Batas berlaku **per pesanan**, bukan per orang. Penyerang tetap bisa mengulang permintaan. Throttle `20/menit` di `/register/pay` kini benar-benar per IP karena #3 sudah diperbaiki, tetapi pada event gratis 20 × 10 = 200 tiket per menit per IP masih mungkin. Usul: batas per email/NIK per event, atau verifikasi email sebelum tiket gratis berstatus PAID.
- Belum ada job terjadwal yang mengubah `UNPAID` kedaluwarsa menjadi `EXPIRED`. Kalau callback EXPIRED dari Tripay tidak pernah datang, reservasi tetap tertahan.
- Jumlah `participants` belum dicocokkan dengan jumlah tiket. Kelebihan data peserta diabaikan; kekurangan memicu error di `processPayment`, yang kemudian ditangkap dan dikembalikan sebagai pesan.

## 2. Kunci throttle login (sedang)

**Pilihan:** throttle dipindah dari middleware `throttle:admin-login` ke `AuthController::login`. Kuncinya kini milik aplikasi (`admin-login|{email}|{ip}`) dan hanya memakai API publik `RateLimiter` (`tooManyAttempts`/`hit`/`clear`/`availableIn`). Pola ini sama dengan starter kit resmi Laravel.

**Alasan tidak meniru `md5('admin-login'.$key)`:** di `ThrottleRequests.php:134` bentuk kunci internal bergantung pada flag `ThrottleRequests::$shouldHashKeys`. Nilainya bisa `md5(nama.kunci)` atau `nama:kunci`. Meniru detail ini berarti reset bisa diam-diam rusak lagi saat Laravel berubah. Sebagai bonus, kini hanya login **gagal** yang dihitung, jadi login yang berhasil tidak memakan jatah.

**Diubah**
- `app/Http/Controllers/AuthController.php`: gagal ke-6 dalam 60 detik menghasilkan **429** dengan header `Retry-After`, sama seperti perilaku lama. Login berhasil mengosongkan hitungan.
- `routes/web.php`: middleware `throttle:admin-login` dilepas dari `POST /admin/login`.
- `app/Providers/AppServiceProvider.php`: limiter bernama `admin-login` dihapus.
- `app/Listeners/ResetLoginThrottle.php`: **dihapus**, karena tugasnya kini dikerjakan controller.

**Tes:** `tests/Feature/AdminLoginThrottleTest.php`
- `test_successful_login_resets_failed_attempt_counter`: 4 kali salah, 1 kali benar, lalu 2 kali salah lagi menghasilkan 302, bukan 429. Di kode lama hasilnya 429.
- `test_sixth_failed_attempt_returns_429_even_with_correct_password` *(penjaga)*: kuncian tetap bekerja.

**Risiko tersisa**
- Kunci masih `email|ip`. Penyerang yang punya banyak IP (botnet) tetap bisa mencoba 5 kali per IP. Usul: tambahkan limiter per email saja, misalnya 20/jam.
- **Bug lama (tidak diperbaiki, di luar cakupan):** `AuthController::logout` memanggil `route('admin.login')`, padahal nama rute yang ada adalah `login`. Akibatnya logout menghasilkan **500**, meskipun sesi sudah terhapus sebelum error. Perbaikannya satu baris.

## 3. Proxy tepercaya (sedang)

**Diubah**
- `bootstrap/app.php`: `trustProxies(at: '*')` dihapus.
- `config/trustedproxy.php` (baru): `'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1')`. Middleware `TrustProxies` bawaan Laravel membaca `config('trustedproxy.proxies')` saat request, sehingga tetap jalan dengan `config:cache`. Konfigurasi tidak ditaruh di closure `withMiddleware` karena closure itu berjalan sebelum `.env` dimuat.
- `.env.example`: `TRUSTED_PROXIES=127.0.0.1,::1`.

**Kenapa localhost cukup:** `cloudpanel/nginx-vhost.conf` meneruskan request langsung ke PHP-FPM lewat fastcgi. Jadi `REMOTE_ADDR` sudah berisi IP klien asli, dan HTTPS terdeteksi dari `fastcgi_param HTTPS` tanpa perlu header X-Forwarded-Proto. Bila ada nginx atau Varnish lokal di depan, alamatnya 127.0.0.1. Dengan kondisi itu, Symfony mengambil IP paling kanan yang tidak tepercaya, sehingga nilai paling kiri buatan penyerang diabaikan.

**Tes:** `tests/Feature/TrustedProxyThrottleTest.php`
- `test_spoofed_forwarded_for_from_direct_client_does_not_bypass_login_throttle`: klien langsung (`203.0.113.10`) dengan XFF berganti tiap percobaan tetap kena 429 di percobaan ke-6.
- `test_client_behind_local_proxy_cannot_rotate_leftmost_forwarded_for`: lewat proxy lokal dengan XFF `"{acak}, 203.0.113.10"` tetap kena 429 di percobaan ke-6. Di kode lama keduanya menghasilkan 302 terus.

**Risiko tersisa**
- **Wajib dicek saat deploy:** kalau domain memakai Cloudflare dengan proxy oranye (dokumen menyarankan DNS Only), atau aplikasi dipindah ke Laravel Cloud/load balancer, isi `TRUSTED_PROXIES` dengan rentang IP-nya. Kalau tidak, semua pengunjung terlihat ber-IP proxy dan berbagi satu jatah throttle. Ini gagal ke arah aman, tetapi mengganggu pengguna.
- Konfigurasi proxy di server produksi tidak saya akses. Kesimpulan di atas berasal dari berkas vhost di repo.

## 4. Callback PAID setelah EXPIRED/FAILED (sedang)

**Diubah**
- `app/Models/Transaction.php`: dua metode baru, masing-masing dijalankan di dalam `DB::transaction` dengan `lockForUpdate` pada baris transaksi.
  - `markAsPaid(array $attributes = []): bool`: `reserved_count` hanya dikurangi bila status sebelumnya `UNPAID`, karena hanya status itu yang masih memegang reservasi. Dari `EXPIRED`/`FAILED` cukup `sold_count` yang bertambah. Kalau sudah `PAID`, metode mengembalikan `false` dan tidak mengubah apa pun.
  - `releaseReservation(string $status): bool`: `UNPAID` diubah ke `EXPIRED`/`FAILED` dan reservasi dilepas tepat sekali.
- Pemakai metode itu, menggantikan salinan logika yang sebelumnya ada di tiga tempat:
  - `TripayCallbackController.php` (cabang PAID dan EXPIRED/FAILED)
  - `AdminController::markAsPaid`
  - `OrderController::simulatePay`
- Pembuatan BIB, email, dan Meta CAPI hanya berjalan bila transisi benar-benar terjadi. Perilaku ini sama dengan sebelumnya.

**Efek samping yang menguntungkan:** penguncian baris juga menutup race callback paralel (#6 tahap 1, satu invoice terproses dua kali). Efek ini hanya terbukti lewat logika kode dan uji berurutan; uji paralel terhadap MySQL **belum** dijalankan.

**Tes:** `tests/Feature/PaymentStatusTransitionQuotaTest.php`
- `test_late_paid_callback_after_expired_does_not_release_reservation_twice`: UNPAID → EXPIRED → PAID menghasilkan `reserved = 0`, `sold = 2`. Di kode lama `reserved = -2`.
- `test_paid_then_expired_then_paid_callbacks_count_the_sale_once` *(penjaga)*: urutan PAID → EXPIRED → PAID tidak pernah membuat nilai negatif.
- `test_admin_mark_paid_on_failed_transaction_does_not_release_reservation_twice`: FAILED lalu mark-paid oleh admin menghasilkan `reserved = 0`. Di kode lama `-2`.

**Risiko tersisa**
- Pembayaran terlambat setelah EXPIRED tetap **diterima**, karena uangnya sudah masuk. Bila kuota sempat habis terjual ke orang lain di antara dua kejadian itu, `sold_count` bisa melebihi `quota` (oversell kecil yang sah secara pembayaran). Belum ada peringatan otomatis untuk kasus ini.
- Jalur gagal di `RegistrationController::processPayment` (Tripay error, lalu FAILED) tidak diubah. Jalur itu melepas reservasi transaksi yang baru dibuat, sebelum ada callback.

## 5. `db:seed` ulang menimpa data (sedang)

**Diubah**
- `database/seeders/DatabaseSeeder.php`: semua `updateOrCreate` dan `SystemSetting::set` diganti `firstOrCreate`. Ini berlaku untuk ukuran jersey, event demo, kategori, dan semua setting. Nilai demo kini hanya dipakai pada instalasi baru.

**Tes:** `tests/Feature/SeederIdempotencyTest.php`
- `test_reseeding_keeps_manually_changed_settings_and_catalog`: setelah seed pertama, nilai berikut diubah manual, lalu `db:seed --force` dijalankan lagi. Semua nilai bertahan:
  - token Mailketing, `tripay_private_key`, `tripay_sandbox=0`
  - judul dan `is_default` event
  - harga 999999 dan kuota 7 untuk kategori 5K
  - jersey XS yang dinonaktifkan

  Di kode lama token kembali ke nilai literal dari repo.
- `test_seeding_empty_database_creates_demo_data` *(penjaga)*: instalasi baru tetap mendapat data demo.

**Risiko tersisa**
- Seeder masih **menanam** kunci Tripay legacy dan token Mailketing literal pada instalasi baru, dan nilai itu masih tercatat di riwayat git. Kunci legacy itu tetap diterima sebagai kunci alternatif callback di mode produksi (temuan #1 tahap 2). Usul: pisahkan seeder demo dari seeder produksi, cabut atau rotasi kedua kredensial, dan periksa `tripay_sandbox_private_key` di DB produksi.
- Database yang **sudah** ditimpa oleh seed sebelumnya tidak dipulihkan. Periksa setting produksi secara manual.

## 6. Mode Tripay gagal-terbuka (sedang)

**Diubah**
- `app/Services/TripayService.php`: metode baru `allowsPaymentSimulation()`. Simulasi hanya diizinkan bila **semua** sumber berikut sepakat bahwa lingkungan ini bukan produksi:
  1. `APP_ENV` termasuk allowlist `local` atau `testing`. Nilai `prod`, `staging`, kosong, dan lainnya diblokir.
  2. Untuk `APP_ENV=local`, `TRIPAY_ALLOW_SIMULATION=true` wajib diset. Ini menutup server yang masih memakai `local` dari `.env.example`.
  3. `TRIPAY_MODE` (kini dibaca lewat `services.tripay.mode`) kosong atau persis `sandbox`. Nilai lain, termasuk yang tidak dikenali, dianggap produksi.
  4. `TRIPAY_SANDBOX` di-parse dengan `FILTER_VALIDATE_BOOL`. Nilai `false`, `off`, `no`, `production`, atau yang tidak dikenali dianggap produksi.
  5. Setting DB menyatakan sandbox.
- `app/Http/Controllers/OrderController.php`: guard `simulatePay` dan tombol simulasi di `show` sama-sama memakai `allowsPaymentSimulation()`.
- `config/services.php`: kunci `tripay.mode` dan `tripay.allow_simulation`.
- `.env.example`: `TRIPAY_MODE=` dan `TRIPAY_ALLOW_SIMULATION=false`.

**Yang sengaja tidak diubah:** `isSandbox()`, yaitu mode yang memilih kunci API dan base URL untuk pembayaran sungguhan. Kalau `TRIPAY_SANDBOX`/`TRIPAY_MODE` dibuat mengalahkan setting DB, deploy yang saat ini berjalan bisa pindah ke kunci produksi yang mungkin belum diisi, dan pembayaran putus. Sesuai aturan tugas, bagian ini saya laporkan dan tidak saya paksakan. Perlu keputusan Anda.

**Tes:** `tests/Feature/PaymentSimulationGuardTest.php`
- `test_simulate_pay_returns_403_when_any_source_signals_production` memakai 8 data set:
  - `APP_ENV=prod`
  - `APP_ENV=staging`
  - `local` tanpa izin simulasi
  - `TRIPAY_MODE=production`
  - `TRIPAY_MODE=live`
  - `TRIPAY_SANDBOX=false`
  - `TRIPAY_SANDBOX=off`
  - `TRIPAY_SANDBOX=production`

  Semuanya diuji dengan setting DB sandbox, dan semuanya menghasilkan 403 dengan status tetap UNPAID. Di kode lama kedelapannya menghasilkan 302 dan status PAID.
- `test_order_page_hides_simulate_button_when_app_env_is_not_allowlisted`: tombol simulasi tersembunyi di `APP_ENV=prod`.
- `test_local_environment_with_explicit_opt_in_allows_simulation` *(penjaga)*: `local` dengan izin tetap bisa simulasi.

**Risiko tersisa**
- **Perubahan perilaku untuk developer:** di `.env` lokal yang sekarang (`APP_ENV=local`), tombol simulasi **hilang** sampai `TRIPAY_ALLOW_SIMULATION=true` ditambahkan. `.env` tidak saya ubah.
- Rute `simulate-pay` masih terdaftar di semua lingkungan. Pengamannya ada di controller.
- Callback belum memverifikasi `total_amount` (temuan #1 tahap 2), dan belum ada di daftar perbaikan ini.

---

## Ringkasan berkas

| Berkas | Nomor |
|---|---|
| `app/Http/Controllers/RegistrationController.php` | 1 |
| `resources/views/registration/step1_tickets.blade.php` | 1 |
| `app/Http/Controllers/AuthController.php` | 2 |
| `routes/web.php` | 2 |
| `app/Providers/AppServiceProvider.php` | 2 |
| `app/Listeners/ResetLoginThrottle.php` (dihapus) | 2 |
| `bootstrap/app.php`, `config/trustedproxy.php` (baru) | 3 |
| `app/Models/Transaction.php` | 4 |
| `app/Http/Controllers/TripayCallbackController.php`, `AdminController.php` | 4 |
| `app/Http/Controllers/OrderController.php` | 4, 6 |
| `database/seeders/DatabaseSeeder.php` | 5 |
| `app/Services/TripayService.php`, `config/services.php` | 6 |
| `.env.example` | 3, 6 |

Tes baru (23): `TicketOrderLimitTest` (4), `AdminLoginThrottleTest` (2), `TrustedProxyThrottleTest` (2), `PaymentStatusTransitionQuotaTest` (3), `SeederIdempotencyTest` (2), `PaymentSimulationGuardTest` (10).

Tidak ada commit. Semua perubahan ada di working tree.
