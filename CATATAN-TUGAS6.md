# Catatan Tugas 6 — Verifikasi nominal di callback Tripay

## Apa yang diubah

Berkas yang disentuh (3): `app/Http/Controllers/TripayCallbackController.php`,
`tests/Feature/TripayCallbackAmountTest.php` (baru), dan catatan ini.

- `handle()`: di cabang `PAID`, sebelum `markAsPaid()`, sekarang memanggil
  `paidAmountMatches()`. Status `EXPIRED`/`FAILED` tidak diperiksa nominalnya karena
  tidak memindahkan uang.
- `paidAmountMatches()`:
  - `total_amount` tidak ada atau `null` → **diterima**, dicatat
    `Log::warning("... tanpa total_amount, nominal tidak bisa diverifikasi")`.
  - `total_amount` tidak numerik, atau tidak sama dengan `grand_total` → **ditolak**,
    dicatat `Log::warning` dengan `invoice`, `received_amount`, `expected_amount`.
- Normalisasi: keduanya diubah ke **sen** sebagai integer (`round(x * 100)`) lalu
  dibandingkan dengan `!==`. Jadi `"204250.00"` (cast `decimal:2`) cocok dengan `204250`,
  dan `"204250"` berupa string juga cocok. Tidak ada `==` mentah pada string.
- Yang **tidak** disentuh: `return_url`, `callback_url`, `merchant_ref`, payload kirim ke
  Tripay, `validateCallback()`.

## Apakah `grand_total` sudah termasuk biaya?

Ya. Alurnya di `RegistrationController::processPayment`:

1. Transaksi dibuat dengan perkiraan `grand_total = subtotal + 4500`.
2. Setelah `TripayService::createTransaction()` berhasil, `grand_total` **ditimpa** dengan
   `amount` dari respons Tripay (`subtotal + biaya pelanggan`), dan `fee_amount` dengan
   `total_fee`.
3. Kalau pembuatan di Tripay gagal, transaksi langsung `FAILED`, jadi tidak ada transaksi
   `UNPAID` yang masih memakai angka perkiraan.

Di callback Tripay, `total_amount` adalah jumlah yang dibayar pelanggan, sama dengan
`amount` saat transaksi dibuat. Biaya merchant dikirim terpisah (`fee_merchant` /
`amount_received`) dan tidak mengurangi `total_amount`. Jadi `grand_total` adalah angka
yang tepat untuk dibandingkan, dan kolom `fee_amount` tidak perlu dihitung ulang.

Semua tes lama yang mengirim callback memakai `total_amount` yang sama dengan
`grand_total`, jadi lulus tanpa diubah.

## Keputusan kode balasan: `200` + `success: false`

- Callback ini **sah** (tanda tangan HMAC valid) dan formatnya benar. Yang salah adalah
  datanya, dan mengirim ulang data yang sama tidak akan memperbaikinya. `400` berarti
  "request-mu rusak", yang tidak tepat di sini, dan bisa memicu retry atau peringatan
  gagal kirim di dasbor Tripay tanpa manfaat.
- `success: false` tetap memberi tanda di log callback Tripay bahwa merchant tidak
  menerima pembayaran itu, jadi bisa ditelusuri dari dua sisi.
- Kalau Tripay ternyata tetap retry saat `success: false`, itu aman: setiap retry
  ditolak lagi dengan cara yang sama, transaksi tetap `UNPAID`, dan hanya menambah baris
  log.

## Hasil tes

`php artisan test`: **111 lulus / 556 assertion** (sebelumnya 106 / 539, +5 tes baru,
106 tes lama tidak diubah).

Tes baru di `tests/Feature/TripayCallbackAmountTest.php`:

| Tes | Hasil yang diharapkan |
|---|---|
| nominal cocok (`204250`) | `PAID`, `success: true` |
| nominal `1` | tetap `UNPAID`, `success: false`, satu `Log::warning` berisi invoice, diterima `1`, seharusnya `204250` |
| nominal `204251` | tetap `UNPAID`, `success: false` |
| tanpa `total_amount` | `PAID` (kompatibilitas) |
| `grand_total` dibaca sebagai `"204250.00"`, callback `204250` | `PAID` |

Tes juga dijalankan terhadap controller **lama**: dua tes penolakan (nominal `1` dan
nominal lebih besar) gagal di sana. Jadi tes ini benar-benar menangkap bug yang dilaporkan.

## Risiko yang tersisa

1. **Tripay mengirim nominal setelah dipotong biaya.** Kalau suatu saat `total_amount`
   berisi angka bersih (setelah dipotong biaya merchant), semua pembayaran sah akan ditolak.
   Menurut format callback Tripay ini tidak terjadi (angka bersih ada di
   `amount_received`), tapi saya **belum bisa memeriksanya dengan payload produksi
   asli**: akses query database ditolak di sesi ini. **Saran setelah deploy:** cocokkan
   `raw_payload->total_amount` di `payment_logs` (event `webhook_received`) dengan
   `transactions.grand_total` untuk beberapa pembayaran asli terakhir, lalu pantau log
   untuk "nominal tidak cocok".
2. **Pembayaran yang ditolak tidak otomatis pulih.** Kalau ada pembayaran sah yang
   tertolak (karena poin 1 atau sebab lain), pelanggan sudah membayar tapi transaksinya
   tetap `UNPAID` sampai kedaluwarsa. Pemulihannya lewat tandai lunas manual oleh admin.
   Log peringatan memuat invoice dan kedua nominal untuk penelusuran.
3. **Fallback `amount` di `TripayService`.** Kalau respons Tripay tidak memuat `amount`,
   `grand_total` dihitung `subtotal + total_fee`. Kalau biaya ditanggung merchant,
   `total_fee` ikut biaya merchant, sehingga `grand_total` lebih besar dari yang dibayar
   pelanggan dan callback akan ditolak. Ini hanya terjadi kalau respons Tripay tidak
   lengkap, yang belum pernah terlihat.
4. **Callback tanpa `total_amount` tetap diterima.** Ini disengaja untuk kompatibilitas,
   tapi artinya penyerang yang punya kunci privat bisa melewati pemeriksaan nominal
   dengan menghapus field itu. Pertahanan utamanya tetap tanda tangan HMAC. Kalau log
   menunjukkan Tripay selalu mengirim `total_amount`, kasus ini bisa diubah jadi tolak.
5. **Pembulatan ke sen.** Nilai bersen (mis. `204250.50`) dibandingkan dengan tepat, jadi
   tidak ada toleransi selisih. Itu benar selama Tripay dan `grand_total` sama-sama dalam
   rupiah penuh, seperti sekarang.
