# Catatan Pembaruan Dependensi Keamanan

Branch `update-deps` sudah di-rebase ke atas `main` (`ec0c1bc`). Rebase berjalan **tanpa konflik**.
Commit dependensi sekarang `f1ef44b` (dulu `54f5ef4`). Isinya tetap sama dan hanya menyentuh `composer.lock`.

- `composer audit`: **32 advisory → 0**
- `php artisan test`: **106 lulus / 539 assertion**, sama persis dengan `main`
- `route:list`, `about`, `config:cache` / `config:clear`: semuanya berjalan tanpa error
- Tidak ada kode aplikasi yang diubah. `composer.json` juga tidak diubah (`content-hash` sama).
- `return_url`, `callback_url`, `merchant_ref`, dan `amount` tidak disentuh.
- Langkah 5 (menurunkan paket yang gagal) tidak perlu dijalankan karena tidak ada tes yang gagal.

> Catatan: `main` ternyata punya **10** commit di atas titik cabang lama (`ecd000d`), bukan 6.
> Rebase tetap aman karena `git diff main update-deps` hanya berisi `composer.lock`.
> Pesan commit `f1ef44b` masih menyebut "101 tes lulus (524 assertion)". Angka itu hasil uji di basis lama.
> Hasil uji di basis sekarang adalah angka di atas.

---

## 1. `composer audit` sebelum dan sesudah

### Sebelum (lock di `main`): 32 advisory di 7 paket

| Paket | Jumlah | Yang paling berat |
|---|---|---|
| `laravel/framework` v13.34.0 | 18 | **2 high**: DoS lewat body JSON rekayasa (CVE-2026-142612); DoS validasi `numeric` lewat eksponen ekstrem (CVE-2026-142610) |
| `symfony/http-foundation` v8.1.8 | 5 | Shortcut trusted proxy `private_ranges`; URL hasil generate bisa menunjuk ke host pilihan klien |
| `symfony/routing` v8.1.8 | 3 | Host placeholder bisa dipakai untuk melewati kontrol akses berbasis path |
| `symfony/http-kernel` v8.1.8 | 2 | Header forwarded yang tidak tepercaya pada inline fragment |
| `symfony/mailer` v8.1.7 | 2 | `require_tls` bisa dilewati oleh MITM; balasan yang disisipkan setelah STARTTLS ikut dipercaya |
| `symfony/mime` v8.1.7 | 1 | Injeksi header email lewat nama parameter MIME |
| `symfony/yaml` v8.1.9 | 1 | Waktu parse eksponensial |

Advisory `laravel/framework` yang lain berderajat medium/low. Isinya antara lain: bypass validasi `exists` di MySQL dengan input int/bool, bypass validasi file lewat `Request::all()`, XSS di attribute bag komponen Blade, kedaluwarsa signed URL yang bisa dilewati, guard mass-assignment yang bisa dilewati, dan spoofing IP di TrustProxies untuk Forge/Vapor.

### Sesudah

```
$ composer audit
No security vulnerability advisories found.
```

## 2. Paket yang naik

| Paket | Lama | Baru | Jenis |
|---|---|---|---|
| `laravel/framework` | v13.34.0 | **v13.45.0** | minor (11 rilis) |
| `laravel/prompts` | v0.3.24 | v0.3.28 | patch (wajib untuk framework 13.44+) |
| `symfony/http-foundation` | v8.1.8 | v8.1.13 | patch |
| `symfony/http-kernel` | v8.1.8 | v8.1.13 | patch |
| `symfony/mailer` | v8.1.7 | v8.1.12 | patch |
| `symfony/mime` | v8.1.7 | v8.1.12 | patch |
| `symfony/routing` | v8.1.8 | v8.1.12 | patch |
| `symfony/yaml` | v8.1.9 | v8.1.13 | patch |

Tidak ada paket yang ditambah atau dihapus. Paket lain tetap di versi yang sama.

## 3. Tes

```
$ php artisan test --compact
tests: 106, passed: 106, assertions: 539
```

## 4. Pemeriksaan boot

| Perintah | Hasil |
|---|---|
| `php artisan route:list` | OK. 47 rute aplikasi (`--except-vendor`), 51 rute total. Sama dengan catatan commit sebelumnya. |
| `php artisan about` | OK. Laravel 13.45.0, PHP 8.4.23, env `local`, driver tidak berubah (sqlite, database session/cache/queue, mail `log`). |
| `php artisan config:cache` | OK. "Configuration cached successfully." |
| `php artisan config:clear` | OK. Cache dibersihkan lagi supaya lingkungan lokal tidak berubah. |

> `about` menunjukkan PHP **8.4.23**, padahal CLAUDE.md menyebut PHP 8.5.
> Batas `composer.json` adalah `^8.3`, jadi keduanya aman. Tes di atas berjalan di 8.4.
> Sebaiknya pastikan versi PHP di server produksi (lihat bagian 6).

## 5. Risiko yang tersisa (hasil membaca diff vendor)

Diff vendor dibandingkan dengan instalasi lock lama di direktori sementara.
Ukuran diff: framework 401 berkas, http-foundation 29, http-kernel 26, routing 16, mime 12, yaml 7, mailer 3, prompts 18.
Yang dicatat di bawah hanya perubahan perilaku pada area yang benar-benar dipakai aplikasi ini.

### Perlu dicek di server

1. **`TRUSTED_PROXIES='*'` sekarang hanya memercayai satu hop.**
   Di `Illuminate\Http\Middleware\TrustProxies`, nilai `*` dulu memercayai `0.0.0.0/0` dan `::/0`. Sekarang yang dipercaya hanya `REMOTE_ADDR` (pemanggil langsung).
   Bawaan aplikasi adalah `127.0.0.1,::1` (`config/trustedproxy.php`), jadi tidak terpengaruh.
   Kalau produksi memakai `*` di belakang lebih dari satu proxy (misalnya Cloudflare lalu nginx), `$request->ip()` bisa berubah menjadi IP proxy. Akibatnya throttle login dan pembayaran bisa menghitung semua orang sebagai satu IP.
   Deteksi otomatis Forge/Vapor juga diperketat, tetapi tidak relevan untuk CloudPanel.

2. **Penentuan base URL/URI di Symfony `Request` berubah** (`prepareBaseUrl`, `prepareRequestUri`).
   URI yang diawali `//` atau `/\` sekarang menghasilkan base URL kosong. Pencocokan nama skrip sekarang harus tepat satu segmen path.
   Untuk vhost CloudPanel standar (`root .../public`, `try_files ... /index.php`) seharusnya tidak ada efeknya.
   Risiko baru muncul kalau aplikasi dipasang di subdirektori atau ada rewrite yang tidak biasa.

3. **`ResolveEventDomain` memakai `$request->getHost()`.**
   Diff tidak mengubah `getHost()`. Yang berubah adalah header forwarded untuk sub-request dari `127.0.0.1`, dan hanya berlaku bila variabel server `SYMFONY_SUB_REQUEST_TRUSTED_HEADER_SET` diset. Variabel itu tidak bisa dikirim klien.
   Meski begitu, routing custom domain adalah jalur kritis, jadi tetap perlu diuji manual.

### Berubah, tetapi kemungkinan besar aman untuk aplikasi ini

4. **`Request::all()` saat ada upload.** Input teks yang tidak kosong sekarang menang atas file dengan kunci yang sama. Sebelumnya file yang menang.
   Ini berlaku untuk form admin dengan `hero_image`. Form normal tidak mengirim field teks bernama `hero_image`, jadi tidak ada efek.
5. **Batas ukuran kunci input 20 MB** di `TransformsRequest` (TrimStrings/ConvertEmptyStrings). Kalau terlewati, muncul `PostTooLargeException`. Batas ini jauh di atas ukuran form pendaftaran.
6. **Validasi `exists`/`unique`.** Nilai int/bool sekarang dikirim sebagai string ke query. Ini dipakai di `exists:events,id`, `exists:jersey_sizes,id`, `unique:events,slug`, dan `unique:events,custom_domain`. Perilaku untuk input form (string) tidak berubah.
7. **Cast `decimal:2`.** Nilai dengan eksponen di atas 1000 (misalnya `1e5000`) sekarang melempar `MathException`. Kolom `price`, `grand_total`, dan sejenisnya hanya berisi angka normal.
8. **Guard mass-assignment.** Pencocokan `$guarded` sekarang juga membandingkan bentuk StudlyCase. Akibatnya guard bisa menjadi lebih ketat, tidak lebih longgar. Model `User` memakai `#[Fillable]`.
9. **Attribute bag komponen Blade.** Objek `Stringable` sekarang di-escape. Aplikasi tidak punya komponen Blade (`resources/views/components` tidak ada).
10. **HTTP client** (dipakai untuk memanggil Tripay, Mailketing, dan Meta CAPI). Perubahannya hanya: penggantian `{placeholder}` di URL kini dilewati bila tidak ada `urlParameters`. Payload dan header tidak berubah.
11. **Session `json`.** UTF-8 yang tidak valid sekarang diganti, tidak lagi membuat `json_encode` gagal. Aplikasi memakai serialisasi bawaan, jadi tidak terpengaruh.
12. **`symfony/mailer` / `mime`.** Ini perbaikan TLS dan header. Pengiriman email aplikasi lewat API HTTP Mailketing, bukan SMTP, jadi efeknya minimal.
13. **`laravel/prompts`.** Hanya dipakai untuk tampilan CLI `artisan`.

### Tidak tercakup oleh pemeriksaan ini

- Tes berjalan di SQLite. Perubahan `DatabasePresenceVerifier` khusus MySQL/MariaDB (perbaikan bypass `exists`) **tidak teruji** di sini.
- Tidak ada panggilan nyata ke Tripay sandbox atau Mailketing. Panggilan HTTP di tes di-fake.
- Pemeriksaan di atas dibatasi pada area yang dipakai aplikasi. Perubahan di Queue, Redis, Broadcasting, JsonApi, dan sejenisnya tidak ditelaah baris per baris.

## 6. Langkah uji yang disarankan sebelum merge ke produksi

1. **Staging dengan MySQL dan PHP versi produksi.** Jalankan `composer install --no-dev`, `php artisan migrate --pretend` (harus kosong, tidak ada migrasi baru), lalu `config:cache`, `route:cache`, dan `view:cache`.
2. **Cek `TRUSTED_PROXIES` di `.env` produksi.** Kalau nilainya `*`, ganti dengan daftar IP proxy yang eksplisit sebelum deploy (poin 5.1).
   Setelah deploy, pastikan `request()->ip()` di log menunjukkan IP klien asli, bukan IP proxy.
3. **Alur pendaftaran ujung ke ujung di Tripay sandbox:**
   pilih tiket → isi peserta → checkout → bayar di sandbox → callback PAID diterima → status transaksi `PAID` → email terkirim.
4. **Callback ditolak:** callback dengan signature salah harus mendapat 403, dan payload rusak harus mendapat 400.
5. **Custom domain:** buka satu event lewat custom domain-nya dan satu lewat domain utama. Pastikan event yang tampil benar, dan redirect/URL yang dihasilkan tetap di host yang benar.
6. **Admin:** login, coba salah password sampai kena throttle, buat atau edit event dengan unggah `hero_image`, buat slug duplikat (harus ditolak `unique`), lalu logout.
7. **Validasi `exists` di MySQL:** kirim `event_id` yang tidak ada ke langkah 1 pendaftaran. Hasilnya harus error validasi.
8. Setelah deploy, pantau `storage/logs` selama 24 jam untuk `PostTooLargeException`, `MathException`, dan error 4xx/5xx di `/api/tripay/callback`.

**Rollback:** kembalikan `composer.lock` ke versi di `main` lalu jalankan `composer install --no-dev`. Tidak ada migrasi atau perubahan kode yang perlu dibatalkan.
