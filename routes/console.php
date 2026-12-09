<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pantau antrean email & Meta CAPI. Kalau worker mati atau ada job gagal
// permanen, ini menulis CRITICAL ke log supaya tidak hilang diam-diam.
Schedule::command('queue:check-outbound --warn-age=600')
    ->everyTenMinutes()
    ->withoutOverlapping();
