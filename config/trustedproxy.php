<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxy Tepercaya
    |--------------------------------------------------------------------------
    |
    | Hanya proxy di daftar ini yang boleh menentukan IP klien lewat header
    | X-Forwarded-*. Dulu semua alamat dipercaya ('*'), sehingga siapa pun bisa
    | memalsukan IP dan melewati throttle login/pembayaran.
    |
    | Bawaan hanya localhost: deploy CloudPanel (cloudpanel/nginx-vhost.conf)
    | meneruskan ke PHP-FPM via fastcgi, jadi REMOTE_ADDR sudah IP klien asli;
    | bila ada nginx/Varnish lokal di depan, alamatnya 127.0.0.1.
    |
    | Kalau situs dipasang di belakang Cloudflare (proxy oranye) atau load
    | balancer, isi TRUSTED_PROXIES dengan rentang IP-nya, dipisah koma.
    | Jangan pakai '*' kecuali memang tidak ada jalur langsung ke server.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),

];
