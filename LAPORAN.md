# Laporan Audit — regrun

## Ringkasan

Kontrol dasar sudah ada, tetapi batas kepercayaan pada callback pembayaran belum aman: kunci sandbox/legacy dan kunci event lain dapat mengesahkan perubahan transaksi produksi. Halaman invoice publik tanpa pembatasan percobaan juga membuka data peserta dan e-ticket bagi siapa pun yang menemukan nomor invoice. Prioritas pertama ialah memperbaiki pemilihan kunci callback, menonaktifkan akun/kredensial bawaan, dan melindungi akses invoice. Beberapa risiko bergantung pada konfigurasi atau akun yang benar-benar dipakai di produksi; kondisi tersebut ditandai **perlu diverifikasi**.

Audit statis mencakup seluruh 98 baris `routes/web.php`, ketujuh controller, seluruh 11 model, `TripayService`, middleware, konfigurasi, seeder, dan view terkait. Dependensi `vendor/` belum terpasang; `composer show laravel/framework` gagal, sedangkan lockfile menunjuk Laravel v13.34.0. Tidak ada pengujian HTTP, brute force, perubahan database, atau akses server produksi. Uji PHP terisolasi di memori dijalankan untuk fallback signature dengan kunci dummy dan perilaku `json_encode`; suite Laravel tidak dijalankan. Hanya berkas laporan ini yang ditambahkan.

## Temuan

### 1. Kunci callback tidak terikat ke transaksi dan lingkungan — BAHAYA: tinggi

- Berkas: `app/Services/TripayService.php:343–374`, `app/Services/TripayService.php:188–201`, `app/Http/Controllers/TripayCallbackController.php:48–77`, `database/seeders/DatabaseSeeder.php:119–122`, `config/services.php:38–43`.
- Apa: `validateCallback()` menerima kunci aktif, kunci profil alternatif, lalu kunci **event mana pun**. Setelah itu controller mencari transaksi secara global melalui `merchant_ref`, tanpa memastikan kunci yang memvalidasi signature memang milik event/profil transaksi tersebut. Profil produksi dapat menerima kunci sandbox atau legacy; seeder dan konfigurasi menyediakan kunci legacy yang sudah tertanam di repo. Controller juga tidak mencocokkan referensi gateway yang tersimpan, nominal, atau jenis event callback; header `X-Callback-Event` hanya dibaca. HMAC sendiri benar, tetapi pemilihan kuncinya terlalu luas.
- Dampak: pemegang salah satu kunci yang diterima dapat membuat payload `PAID` untuk invoice target tanpa pembayaran, lalu memicu e-ticket/BIB. Jika produksi masih menyimpan kunci legacy bawaan dan kunci aktif tidak kosong, pengetahuan isi repo cukup untuk membuat signature yang diterima; **perlu diverifikasi** konfigurasi produksi. Pemegang kunci event A juga dapat menargetkan event B. Ini terpisah dari pembatasan `simulatePay`.
- Bukti (`TripayService.php:355–362`):

  ```php
  // 2. Secondary check against alternate profile private key (prevent dropping webhook if mode was switched)
  $altPrivateKey = $this->isSandbox
      ? (string) (SystemSetting::get('tripay_prod_private_key') ?: '')
      : (string) (SystemSetting::get('tripay_sandbox_private_key') ?: SystemSetting::get('tripay_private_key', ''));

  if (! empty($altPrivateKey)) {
      $altCalculated = hash_hmac('sha256', $jsonPayload, $altPrivateKey);
      if (hash_equals($altCalculated, $incomingSignature)) {
  ```

  Bukti penerimaan lintas event (`TripayService.php:367–373`):

  ```php
  // 3. Multi-domain: Check against any event with custom private key
  try {
      $customEventKeys = Event::whereNotNull('tripay_private_key')->pluck('tripay_private_key')->filter();
      foreach ($customEventKeys as $eventKey) {
          if ($eventKey && hash_equals(hash_hmac('sha256', $jsonPayload, $eventKey), $incomingSignature)) {
              return true;
          }
  ```

- Perbaikan: simpan identitas merchant, lingkungan, referensi gateway, dan nominal yang diharapkan saat transaksi dibuat. Gunakan invoice dalam payload hanya untuk mencari konteks yang belum dipercaya; verifikasi HMAC raw body dengan kunci yang secara khusus terkait transaksi itu sebelum mengubah apa pun. Hapus fallback ke sandbox/legacy/event lain; rotasi kunci bawaan yang pernah dipakai. Validasi jenis callback, referensi dan nominal sesuai kontrak Tripay; rekonsiliasi ke API bila ada ketidakcocokan. Tambahkan regresi penolakan signature sandbox terhadap transaksi produksi dan signature event A terhadap event B.

  Validasi lokal: metode asli `validateCallback()` dipanggil dengan profil produksi dan penyimpanan setting tiruan di memori. Payload yang ditandatangani kunci sandbox dummy menghasilkan `true`. Ini membuktikan fallback kunci, bukan eksploitasi HTTP produksi.

### 2. Seeder membuat atau mereset password admin menjadi nilai tetap — BAHAYA: tinggi

- Berkas: `database/seeders/DatabaseSeeder.php:18–28`, `cloudpanel/domain-setup-guide.md:54–62`, `app/Http/Controllers/AdminController.php:248–256`, `resources/views/admin/login.blade.php:39–49`.
- Apa: seeder memakai `updateOrCreate` untuk akun `admin@regrun.test` dengan password `password`, tanpa pembatasan lingkungan. Panduan deployment menyuruh menjalankan `db:seed --force`; form login bahkan mengisi email dan password bawaan tersebut. Menjalankan seeder ulang juga dapat mengembalikan password akun tersebut ke nilai bawaan meski sebelumnya sudah diganti.
- Dampak: bila akun hasil seed masih ada dengan password tersebut, orang luar dapat login, mengunduh data peserta, mengubah konfigurasi pembayaran, dan menandai transaksi lunas lewat fitur admin. **Perlu diverifikasi** keberadaan akun dan apakah password sudah diganti di produksi.
- Bukti (`DatabaseSeeder.php:21–28`):

  ```php
  User::updateOrCreate(
      ['email' => 'admin@regrun.test'],
      [
          'name' => 'Super Administrator',
          'password' => Hash::make('password'),
          'role' => 'super_admin',
      ]
  );
  ```

- Perbaikan: pisahkan data demo dari bootstrap produksi; jangan buat atau reset akun admin dengan password tetap dalam seeder umum. Sediakan pembuatan admin secara eksplisit dengan password unik dan jangan timpa password akun yang sudah ada. Hapus pengisian kredensial bawaan dari form login. Periksa akun produksi, ganti password terkait, dan cabut sesi aktif bila akun bawaan pernah tersedia untuk publik.

### 3. Invoice publik dapat dienumerasi dan membuka data sensitif — BAHAYA: tinggi

- Berkas: `routes/web.php:39–43`, `app/Http/Controllers/OrderController.php:31–51`, `app/Http/Controllers/RegistrationController.php:376`, `resources/views/order/show.blade.php:16`, `resources/views/order/show.blade.php:130–199`.
- Apa: `GET /order/{invoice}` hanya mencari nomor invoice, tanpa login, token akses terpisah, pemeriksaan pembeli, atau throttle pada aplikasi. Pengecekan domain hanya mencegah pembacaan lintas event di domain khusus; orang lain pada domain event yang benar tetap dapat membacanya. Sufiks dihasilkan oleh `strtoupper(Str::random(5))`: alfabet hasilnya 26 huruf kapital + 10 digit, sehingga **36^5 = 60.466.176 kemungkinan per tanggal**, maksimum sekitar **25,85 bit**. Tanggal dapat diketahui dari waktu pendaftaran; huruf kapital lebih sering muncul daripada digit karena penggabungan huruf kecil/besar, sehingga hasil tidak seragam. Nilainya acak, bukan berurutan, tetapi terlalu pendek untuk dijadikan satu-satunya rahasia akses permanen.
- Dampak: invoice valid dapat dibedakan melalui halaman berhasil versus 404. Untuk ilustrasi hitungan seragam dengan 1.000 invoice pada tanggal yang sama, peluang satu tebakan menemukan salah satunya sekitar 1/60.466; pada asumsi 100 permintaan/detik, rata-rata sekitar 10 menit. Ini ilustrasi matematis, bukan pengukuran kapasitas produksi atau waktu menemukan invoice tertentu. Pada transaksi `PAID`, halaman membuka **email pembeli, nama peserta, nama/nomor BIB, kode tiket dan QR, kategori, ukuran/model jersey, golongan darah, serta nama dan nomor HP kontak darurat**. Status/metode/total/waktu transaksi juga tampil; transaksi `UNPAID` menampilkan kode/VA dan QR pembayaran (`order/show.blade.php:76–89`). **NIK, email peserta, nomor HP peserta, dan nomor HP pembeli tidak dirender oleh view ini**; eager loading model bukan berarti semua kolom terkirim ke browser. Penyalahgunaan tiket untuk pengambilan racepack bergantung pemeriksaan identitas petugas, yang perlu diverifikasi.
- Bukti (`OrderController.php:31–35`):

  ```php
  public function show(Request $request, string $invoice)
  {
      $transaction = Transaction::with(['event', 'items.ticketCategory', 'participants.jerseySize', 'participants.ticketCategory'])
          ->where('invoice_number', $invoice)
          ->firstOrFail();
  ```

  Bukti rute tanpa throttle, bersebelahan dengan rute yang dibatasi (`routes/web.php:39–43`):

  ```php
  // Order & Payment Status
  Route::get('/order/{invoice}', [OrderController::class, 'show'])->name('order.show');
  Route::post('/order/{invoice}/simulate-pay', [OrderController::class, 'simulatePay'])
      ->middleware('throttle:15,1')
      ->name('order.simulate_pay');
  ```

- Perbaikan: pertahankan nomor invoice sebagai identitas bisnis, lalu wajibkan login dengan pemeriksaan kepemilikan atau token acak terpisah minimal 128 bit melalui tautan email. Batasi masa berlaku/rotasi token; jangan menerima invoice saja sebagai bukti hak akses. Tambahkan throttle pencarian invoice dan pemantauan pola 404. Tampilkan data medis/kontak darurat hanya pada konteks yang memang memerlukannya. Batas reverse proxy produksi **perlu diverifikasi**; tidak ada limiter global tambahan pada `bootstrap/app.php:15–25` atau `app/Providers/AppServiceProvider.php:20–23`.

### 4. Semua akun login memperoleh kewenangan admin global — BAHAYA: sedang

- Berkas: `routes/web.php:58–97`, `app/Http/Controllers/AuthController.php:19–29`, `app/Http/Controllers/AdminController.php:248–256`, `app/Http/Controllers/AdminController.php:357–365`, `app/Http/Controllers/AdminController.php:1022–1057`, `database/migrations/0001_01_01_000000_create_users_table.php:20`.
- Apa: login hanya memeriksa email/password; seluruh panel memakai `auth` tanpa pengecekan role, policy, atau hak terhadap event/transaksi. Mutasi data mencari invoice/ID secara global. Kolom `role` tersedia tetapi tidak digunakan untuk membatasi akses, bahkan nilai default tabel adalah `super_admin`. Tidak ditemukan rute pembuatan akun publik; peserta bukan otomatis pengguna login.
- Dampak: bila ada akun staf biasa atau admin event tertentu, akun itu juga dapat menandai transaksi event lain lunas, mengubah peserta/BIB, membaca seluruh data, dan mengganti kredensial pembayaran. **Perlu diverifikasi** apakah memang seluruh akun `users` sengaja merupakan superadmin lintas event; jika ya, tidak ada bukti eskalasi dari akun publik saat ini.
- Bukti (`AdminController.php:248–255`):

  ```php
  public function markAsPaid(string $invoice)
  {
      $transaction = Transaction::where('invoice_number', $invoice)->firstOrFail();

      if ($transaction->status !== 'PAID') {
          $transaction->update([
              'status' => 'PAID',
              'paid_at' => now(),
  ```

- Perbaikan: tetapkan daftar role dan matriks izin yang sesuai operasional. Terapkan gate/policy untuk panel, pelunasan manual, ekspor, perubahan BIB, serta pengaturan kredensial; batasi query ke event yang boleh dikelola pengguna. Ubah default role menjadi hak minimum. Catat pelaku dan alasan pelunasan manual. Jangan menganggap `event_id` dari request sebagai otorisasi.

### 5. Login admin tidak membatasi percobaan — BAHAYA: sedang

- Berkas: `routes/web.php:52–55`, `app/Http/Controllers/AuthController.php:19–34`, `app/Providers/AppServiceProvider.php:20–23`, `bootstrap/app.php:15–25`.
- Apa: endpoint login tidak memakai throttle dan controller tidak mempunyai pembatas percobaan/gagal login. Pembatas `config/auth.php:100` mengatur penerbitan token reset password, bukan `Auth::attempt` ini.
- Dampak: memungkinkan brute force/credential stuffing terhadap akun admin, terutama berbahaya bersama akun bawaan pada temuan 2. Pembatas di infrastruktur produksi **perlu diverifikasi**.
- Bukti (`routes/web.php:52–55`):

  ```php
  // Admin Authentication
  Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
  Route::post('/admin/login', [AuthController::class, 'login'])->name('admin.login.submit');
  Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');
  ```

- Perbaikan: pasang limiter login berdasarkan gabungan email yang dinormalisasi dan IP, ditambah batas agregat IP; beri jeda setelah kegagalan berulang dan catat aktivitas mencurigakan. Contoh batas awal 5 percobaan/menit perlu disesuaikan operasi. Pastikan hanya proxy yang benar-benar dipercaya dapat menentukan IP klien; `bootstrap/app.php:16` saat ini mempercayai semua proxy, sehingga spoofing IP perlu diperiksa bila origin dapat diakses langsung.

### 6. Pemrosesan callback tidak atomik terhadap duplikasi/paralelisme — BAHAYA: sedang

- Berkas: `app/Http/Controllers/TripayCallbackController.php:60–84`, `app/Http/Controllers/TripayCallbackController.php:116–122`, `app/Http/Controllers/AdminController.php:250–261`.
- Apa: status dibaca, diuji, lalu diubah bersama counter kuota lewat query terpisah, tanpa transaksi database dan penguncian baris. Dua callback sah yang bersamaan dapat sama-sama melihat `UNPAID` dan menjalankan pengurangan reservasi/penambahan penjualan. Kegagalan setelah status diubah juga bisa menyisakan pekerjaan kuota/BIB/email yang tidak lengkap; retry kemudian melewati blok `PAID`. Jalur pelunasan manual memiliki pola serupa. Pemeriksaan status sudah mengurangi duplikasi berurutan, tetapi tidak menjamin idempotensi atomik.
- Dampak: hitungan tiket/kuota salah, notifikasi ganda atau tiket yang belum selesai diterbitkan meski status sudah lunas. Ini risiko integritas dari retry/paralelisme callback sah, **bukan** bukti bahwa pihak tanpa signature dapat melunasi transaksi.
- Bukti (`TripayCallbackController.php:70–77`):

  ```php
  // Handle PAID status
  if ($status === 'PAID') {
      if ($transaction->status !== 'PAID') {
          $transaction->update([
              'status' => 'PAID',
              'paid_at' => now(),
              'tripay_reference' => $data['reference'] ?? $transaction->tripay_reference,
          ]);
  ```

- Perbaikan: jalankan transisi status dan penyesuaian kuota/BIB dalam `DB::transaction` dengan penguncian transaksi dan kategori yang konsisten, atau conditional update yang menjamin satu pemenang. Definisikan transisi yang diizinkan termasuk pembayaran terlambat setelah `FAILED/EXPIRED`, agar reservasi yang sudah dilepas tidak dikurangi lagi. Kirim email setelah commit melalui pekerjaan yang bisa diulang secara idempoten. Uji callback paralel, duplikasi, dan kegagalan di tengah pemrosesan.

### 7. CSV peserta meneruskan formula dari input pengguna — BAHAYA: sedang

- Berkas: `app/Http/Controllers/RegistrationController.php:238–252`, `app/Http/Controllers/AdminController.php:498–519`.
- Apa: nama lengkap dan kolom string lain boleh diawali karakter formula spreadsheet. Ekspor menulis nilai itu langsung melalui `fputcsv`; pengutipan CSV tidak menetralkan formula pada aplikasi spreadsheet.
- Dampak: peserta dapat memasukkan misalnya `=1+1` sebagai nama lalu membuatnya dievaluasi saat panitia membuka ekspor. Formula lebih lanjut dapat mengarahkan pengguna ke tautan berbahaya atau mengakses jaringan, bergantung aplikasi spreadsheet dan pengaturan keamanannya; eksekusi perintah atau pencurian data otomatis belum dibuktikan.
- Bukti (`AdminController.php:498–505`):

  ```php
  foreach ($participants as $p) {
      fputcsv($handle, [
          $p->ticket_code,
          $p->bib_number ?? '-',
          $p->bib_name,
          $p->full_name,
          $p->identity_number,
          $p->gender === 'L' ? 'Laki-laki' : 'Perempuan',
  ```

- Perbaikan: netralkan semua sel teks yang dikendalikan pengguna pada saat ekspor, termasuk awalan `=`, `+`, `-`, `@`, tab, dan karakter kontrol yang dapat mendahului formula. Pilih format dengan tipe sel teks eksplisit atau lakukan encoding CSV yang telah diverifikasi pada aplikasi spreadsheet panitia. Jangan mengandalkan `fputcsv` sebagai pencegah formula.

### 8. Kredensial layanan tertanam sebagai default kode — BAHAYA: sedang

- Berkas: `config/services.php:38–48`, `app/Services/TripayService.php:39–44`, `database/seeders/DatabaseSeeder.php:119–129`.
- Apa: selain kunci legacy pembayaran pada temuan 1, konfigurasi dan seeder memuat token Mailketing literal. Default akan dipakai ketika konfigurasi pengganti tidak tersedia. Validitas dan hak token tersebut **perlu diverifikasi**; tidak ada panggilan ke layanan untuk mengujinya dalam audit ini.
- Dampak: siapa pun yang memiliki salinan repo dapat mengetahui kredensial tersebut. Jika masih aktif, akses API dapat disalahgunakan sesuai izin token, misalnya pengiriman email dengan akun layanan. Memindahkan nilainya saja tidak membatalkan nilai yang sudah tersimpan dalam riwayat Git.
- Bukti (`config/services.php:46–50`; nilai token sengaja disamarkan):

  ```php
  'mailketing' => [
      'api_token' => env('MAILKETING_API_TOKEN', '[token literal disamarkan]'),
      'sender_email' => env('MAILKETING_SENDER_EMAIL', 'hi@jelatix.com'),
      'sender_name' => env('MAILKETING_SENDER_NAME', 'Panitia Event Lari'),
  ],
  ```

- Perbaikan: inventarisasi dan rotasi kredensial tertanam yang pernah aktif, hapus default rahasia dan seed rahasia, lalu wajibkan konfigurasi eksplisit melalui penyimpanan rahasia deployment. Pisahkan kredensial sandbox dan produksi; gagal secara aman bila kredensial produksi kosong. Jangan menyalin nilai lama kembali saat menjalankan seeder.

### 9. Default deployment dapat mengaktifkan debug dan simulasi — BAHAYA: sedang

- Berkas: `.env.example:1–5`, `config/app.php:29–42`, `cloudpanel/domain-setup-guide.md:54–62`, `config/services.php:42`, `app/Http/Controllers/OrderController.php:57–64`.
- Apa: `.env.example` menetapkan `APP_ENV=local` dan `APP_DEBUG=true`; panduan deployment menyalinnya lalu mengarahkan penyesuaian database, tanpa instruksi eksplisit mengganti kedua nilai tersebut. Mode Tripay default juga sandbox. Ini risiko konfigurasi, **bukan bukti** server produksi saat ini memakai debug. Jika `local` dan sandbox terbawa bersama-sama, guard `simulatePay` mengizinkan perubahan status menjadi `PAID` tanpa pembayaran.
- Dampak: debug pada exception dapat membeberkan stack trace, path, query dan konteks request yang mungkin memuat data pribadi atau konfigurasi sensitif; tidak berarti seluruh `.env` pasti terbuka. Kombinasi lingkungan nonproduksi dan sandbox juga membuka pelunasan simulasi bagi pengunjung yang mengetahui invoice. Mode sandbox saja tidak cukup membuka simulasi bila lingkungan benar-benar `production`.
- Bukti (`.env.example:1–5`):

  ```dotenv
  APP_NAME=Laravel
  APP_ENV=local
  APP_KEY=
  APP_DEBUG=true
  APP_URL=http://localhost:8000
  ```

- Perbaikan: wajibkan `APP_ENV=production`, `APP_DEBUG=false`, mode dan kredensial Tripay produksi dalam prosedur deployment; bangun ulang cache konfigurasi setelah perubahan. Tambahkan pemeriksaan deployment yang gagal bila kombinasi tersebut tidak sesuai. Pastikan endpoint simulasi hanya tersedia di lingkungan pengembangan/pengujian yang ditentukan secara eksplisit. Verifikasi konfigurasi efektif proses web, bukan hanya isi contoh `.env`.

### 10. JSON mentah memutus atribut checkout dan memungkinkan HTML/XSS pada sesi sendiri — BAHAYA: rendah

- Berkas: `resources/views/registration/step3_checkout.blade.php:17–26`, `app/Http/Controllers/RegistrationController.php:238–252`, `app/Http/Controllers/RegistrationController.php:272–275`.
- Apa: ketiga `{!! !!}` di seluruh view ditemukan pada checkout. Konteks sebenarnya adalah atribut HTML `x-data="..."`, **bukan** elemen `<script>`. `json_encode()` menghasilkan kutip ganda literal; kutip pembuka string JSON sudah menutup atribut HTML. Nama peserta `><img src=x onerror=alert(1)>` lolos aturan string/panjang dan dapat membentuk elemen `img` dengan event handler. JSON yang valid tidak otomatis aman dalam atribut HTML.
- Dampak: injeksi HTML dengan potensi eksekusi JavaScript dan kerusakan komponen checkout pada sesi yang memasukkan data itu. Jalur saat ini menyimpan input di session penginput, dan POST dilindungi CSRF; **belum ditemukan jalur penanaman payload ke sesi korban lain**. Karena itu tidak diklaim sebagai stored XSS lintas pengguna. Eksekusi browser belum diuji; hasil parsing HTML dan konteks output mendukung injeksi elemen. Terkait pertanyaan `</script>`: uji PHP menunjukkan `json_encode` bawaan menghasilkan `<\/script>`, sehingga payload itu sendiri tidak langsung menutup elemen script; masalah nyata di sini adalah kutip atribut HTML.
- Bukti konteks pembuka (`step3_checkout.blade.php:17–19`):

  ```blade
  <div x-data="{
      subtotal: {{ (int)$subtotal }},
      selectedMethod: '{{ $defaultMethod }}',
  ```

  Bukti output mentah pada atribut yang sama (`step3_checkout.blade.php:23–26`):

  ```blade
      fillFromParticipant1() {
          let p1Name = {!! json_encode($participantsData[0]['full_name'] ?? '') !!};
          let p1Email = {!! json_encode($participantsData[0]['email'] ?? '') !!};
          let p1Phone = {!! json_encode($participantsData[0]['phone_number'] ?? '') !!};
  ```

- Perbaikan: serialisasikan data dengan encoder yang sesuai konteks JavaScript, misalnya `Illuminate\Support\Js::from`, dan pastikan hasilnya aman untuk pembungkus atribut HTML. Alternatifnya, letakkan nilai pada atribut data dengan escaping Blade `{{ ... }}` dan baca lewat DOM. Hindari JSON mentah dalam atribut berkutip ganda. Uji nama biasa yang mengandung kutip serta payload HTML, dan pastikan tidak ada elemen/event handler baru yang terbentuk.

## Yang sudah benar

- **Simulasi diblokir di produksi oleh controller**, bukan sekadar menyembunyikan tombol: `OrderController.php:59–62` menolak jika mode Tripay bukan sandbox **atau** lingkungan `production`. `TripayService.php:315–332` membatasi fallback transaksi mock ke lingkungan `testing`. Pertahankan guard ini sambil memperbaiki konfigurasi deployment dan callback.
- **Ada verifikasi HMAC raw body dan perbandingan konstan waktu**: `TripayService.php:343–353` menolak signature/kunci kosong dan memakai `hash_hmac('sha256', ...)` serta `hash_equals`. Masalah temuan 1 terletak pada kunci yang diterima dan pengikatannya ke transaksi, bukan pada algoritme HMAC.
- **Rute operasional admin berada dalam grup `auth`** (`routes/web.php:58–98`). Di luar grup hanya GET/POST `/admin/login` dan POST `/admin/logout` (`routes/web.php:53–55`); tidak ditemukan rute dashboard, ekspor, pengaturan, atau mutasi admin yang terbuka tanpa login. Logout tetap memakai proteksi CSRF web.
- **Pembatas tertentu sudah dipasang**: pembayaran 20/menit, simulasi 15/menit, dan kedua URL callback 60/menit (`routes/web.php:35–50`). Pertahankan, dengan memperhatikan IP proxy yang benar dan kebutuhan retry callback.
- **Pendaftaran memakai transaksi database dan penguncian kategori** untuk pemeriksaan/reservasi kuota (`RegistrationController.php:324–369`). Kategori juga dicocokkan dengan `event_id` (`RegistrationController.php:108`, `344–347`); nilai harga awal berasal dari model kategori, bukan harga request (`RegistrationController.php:115–126`).
- **Tidak ditemukan arbitrary mass assignment dari input publik.** Seluruh model memakai allowlist; tidak ditemukan `$guarded = []`, `unguard`, `forceFill`, atau `create/update($request->all())`. Pendaftaran membangun array eksplisit untuk transaksi, item dan peserta (`RegistrationController.php:385–464`), sehingga field request tambahan seperti `status`, `paid_at`, harga, atau BIB tidak otomatis tersimpan. Daftar field sensitif tetap perlu diperlakukan sebagai API internal tepercaya, bukan filter otorisasi:

  | Model dan lokasi allowlist | Hasil pemeriksaan |
  |---|---|
  | `User.php:25` | Atribut `#[Fillable]` hanya nama, email, password; role tidak fillable. Password di-hash dan password/token disembunyikan (`User.php:26–41`). |
  | `Transaction.php:50–75` | Status, total, `paid_at`, referensi gateway fillable, tetapi ditetapkan melalui pemetaan eksplisit di controller. |
  | `Participant.php:53–79` | PII, relasi, BIB, tiket/QR, status pengambilan fillable; pendaftaran menetapkan field sensitif dari server. |
  | `TicketCategory.php:36–51` | Harga, kuota, counter penjualan/reservasi fillable; perubahan tersedia melalui panel yang memerlukan login. |
  | `TransactionItem.php:26–33` | Relasi, jumlah, harga satuan/subtotal fillable; disusun server dari pilihan tiket di session. |
  | `Event.php:60–94` | Konfigurasi, kredensial, domain dan flag event fillable; controller admin memakai array eksplisit. |
  | `EventDomain.php:25–31` | Domain/relasi dan flag primary/active memakai allowlist. |
  | `JerseySize.php:28–34` | Ukuran, availability dan urutan memakai allowlist. |
  | `SystemSetting.php:12–16` | Key/value/group memakai allowlist; controller settings juga membatasi daftar key (`AdminController.php:1024–1057`). |
  | `PaymentLog.php:28–37` | Metadata/payload log memakai allowlist; input callback dipetakan ke kolom log tertentu. |
  | `EmailLog.php:28–39` | Penerima, relasi dan metadata pengiriman memakai allowlist. |

  Batas validasi yang masih perlu dirapikan: `medical_notes`/`running_club` disimpan dari session tanpa aturan tipe/panjang khusus (`RegistrationController.php:238–252`, `461–462`); `long_sleeve_price` dari admin juga belum divalidasi sebagai angka nonnegatif (`AdminController.php:548–572`, `621`, `675–699`, `760`). Ini bukan bukti pengunjung bisa mengubah harga atau status lewat mass assignment.

- **Seluruh 24 form POST yang ditemukan memiliki `@csrf`.** Empat form GET dipakai untuk filter dan tidak memerlukan token. Contoh token checkout di `registration/step3_checkout.blade.php:100–101`, simulasi di `order/show.blade.php:110–111`, login di `admin/login.blade.php:32–33`. Pengecualian CSRF hanya kedua endpoint webhook (`bootstrap/app.php:22–25`), yang memang perlu autentikasi signature; perbaiki batas kuncinya sesuai temuan 1, bukan menambahkan token form ke callback.
- **Tidak ditemukan SQL injection pada query yang diperiksa.** Seluruh `orderBy`, `orderByDesc`, dan `latest` memakai nama kolom literal, misalnya `AdminController.php:41`, `536–537` dan `PageController.php:35–37`; tidak ditemukan nama kolom `select`/sorting langsung dari request atau raw SQL dalam `app/`. Pola pencarian `where('buyer_name', 'like', "%{$s}%")` (`AdminController.php:228–235`) tetap menjadi parameter binding Query Builder, bukan interpolasi ke teks SQL. `%`/`_` dapat memperluas pencarian, tetapi bukan bukti SQL injection.
