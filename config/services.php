<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tripay' => [
        'merchant_code' => env('TRIPAY_MERCHANT_CODE', 'T39430'),
        // Kunci sandbox dibiarkan sebagai nilai cadangan: bukan rahasia, dan
        // membuat instalasi baru bisa langsung dipakai tanpa mengisi .env.
        'api_key' => env('TRIPAY_API_KEY', 'DEV-KTItaLxH6EY0VqEkbWrPFgkM8yunO9Btd7bMmNMi'),
        'private_key' => env('TRIPAY_PRIVATE_KEY', 'yNQJm-Ozybz-wRDDa-ncqiY-PZ280'),
        'sandbox' => env('TRIPAY_SANDBOX', true),
        // Dibaca oleh penjaga simulasi (TripayService::allowsPaymentSimulation):
        // nilai selain 'sandbox' memblokir simulasi walau setting DB bilang sandbox.
        'mode' => env('TRIPAY_MODE'),
        // Wajib true agar tombol simulasi aktif di APP_ENV=local; .env.example
        // memakai local, jadi server yang lupa mengganti APP_ENV tetap aman.
        'allow_simulation' => env('TRIPAY_ALLOW_SIMULATION', false),
        'callback_url' => env('TRIPAY_CALLBACK_URL'),
    ],

    'mailketing' => [
        // Token tidak lagi ditanam sebagai nilai cadangan di sini, karena token
        // asli bocor di tiga tempat sekaligus (config, seeder, MailketingService).
        // Kunci Tripay sengaja dibiarkan: yang tertanam hanya kunci sandbox.
        'api_token' => env('MAILKETING_API_TOKEN'),
        'sender_email' => env('MAILKETING_SENDER_EMAIL', 'hi@jelatix.com'),
        'sender_name' => env('MAILKETING_SENDER_NAME', 'Panitia Event Lari'),
    ],

];
