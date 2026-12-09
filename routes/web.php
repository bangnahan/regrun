<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\TripayCallbackController;
use App\Http\Middleware\EnsureAdminRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - Running Event Registration & Admin System
|--------------------------------------------------------------------------
*/

// Platform Jelatix Homepage (Delegates to event wizard if on custom event domain)
Route::get('/', [PageController::class, 'home'])->name('register.index');

// Halaman Kepatuhan Legalitas Merchant (Wajib Tripay)
Route::get('/terms', [PageController::class, 'terms'])->name('page.terms');
Route::get('/syarat-ketentuan', [PageController::class, 'terms']);

Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('page.privacy');
Route::get('/kebijakan-privasi', [PageController::class, 'privacy']);

Route::get('/refund-policy', [PageController::class, 'refund'])->name('page.refund');
Route::get('/kebijakan-pengembalian', [PageController::class, 'refund']);

Route::get('/contact', [PageController::class, 'contact'])->name('page.contact');
Route::get('/kontak', [PageController::class, 'contact']);
Route::get('/event/{slug}', [RegistrationController::class, 'index'])->name('register.event');
Route::match(['get', 'post'], '/register/participants', [RegistrationController::class, 'stepParticipants'])->name('register.step_participants');
Route::match(['get', 'post'], '/register/checkout', [RegistrationController::class, 'stepCheckout'])->name('register.step_checkout');
Route::post('/register/pay', [RegistrationController::class, 'processPayment'])
    ->middleware('throttle:20,1')
    ->name('register.process_payment');

// Order & Payment Status
// Throttle membatasi enumerasi invoice tanpa mengubah URL yang dipakai return_url Tripay.
// Prefix 'order-show' wajib: tanpa prefix, hitungannya berbagi kunci (domain|IP) dengan
// throttle polos lain, sehingga melihat halaman order ikut menghabiskan jatah /register/pay.
Route::get('/order/{invoice}', [OrderController::class, 'show'])
    ->middleware('throttle:30,1,order-show')
    ->name('order.show');
Route::post('/order/{invoice}/simulate-pay', [OrderController::class, 'simulatePay'])
    ->middleware('throttle:15,1')
    ->name('order.simulate_pay');

// Tripay Webhook Callback
Route::post('/api/tripay/callback', [TripayCallbackController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('tripay.callback');
Route::post('/tripay/callback', [TripayCallbackController::class, 'handle'])
    ->middleware('throttle:60,1');

// Admin Authentication
Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
// Throttle login ada di AuthController::login (lihat alasannya di sana).
Route::post('/admin/login', [AuthController::class, 'login'])
    ->name('admin.login.submit');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

// Admin Panel Protected Routes
Route::prefix('admin')->middleware(['auth', EnsureAdminRole::class])->name('admin.')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'));
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

    // Modul Rekap Jersey Pabrik (Pivot Matrix & Export)
    Route::get('/jersey-recap', [AdminController::class, 'jerseyRecap'])->name('jersey_recap');
    Route::get('/jersey-recap/export', [AdminController::class, 'exportJerseyCsv'])->name('jersey_recap.export');

    // Manajemen Transaksi
    Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions');
    Route::post('/transactions/{invoice}/mark-paid', [AdminController::class, 'markAsPaid'])->name('transactions.mark_paid');
    Route::post('/transactions/{invoice}/refund', [AdminController::class, 'refundTransaction'])->name('transactions.refund');
    Route::post('/transactions/{invoice}/update-buyer', [AdminController::class, 'updateTransactionBuyer'])->name('transactions.update_buyer');
    Route::post('/transactions/{invoice}/resend-email', [AdminController::class, 'resendEmail'])->name('transactions.resend_email');

    // Manajemen Peserta
    Route::get('/participants', [AdminController::class, 'participants'])->name('participants');
    Route::post('/participants/{id}/toggle-rpc', [AdminController::class, 'toggleRacepack'])->name('participants.toggle_rpc');
    Route::post('/participants/generate-bibs', [AdminController::class, 'generateBibs'])->name('participants.generate_bibs');
    Route::post('/participants/{id}/bib', [AdminController::class, 'updateParticipantBib'])->name('participants.update_bib');
    Route::post('/participants/{id}/jersey', [AdminController::class, 'updateParticipantJersey'])->name('participants.update_jersey');
    Route::get('/participants/export', [AdminController::class, 'exportParticipantsCsv'])->name('participants.export');

    // Manajemen Event & Kuota/Early Bird
    Route::get('/events', [AdminController::class, 'events'])->name('events');
    Route::post('/events', [AdminController::class, 'storeEvent'])->name('events.store');
    Route::post('/events/{id}/update', [AdminController::class, 'updateEvent'])->name('events.update');
    Route::post('/events/{id}/delete', [AdminController::class, 'deleteEvent'])->name('events.delete');
    Route::post('/events/{id}/set-default', [AdminController::class, 'setDefaultEvent'])->name('events.set_default');
    Route::get('/events/{id}/eticket-editor', [AdminController::class, 'eticketEditor'])->name('events.eticket_editor');
    Route::post('/events/{id}/eticket-editor', [AdminController::class, 'saveEticketEditor'])->name('events.eticket_editor.save');
    Route::post('/events/{id}/categories', [AdminController::class, 'storeCategory'])->name('events.categories.store');
    Route::post('/category/{id}/update', [AdminController::class, 'updateCategory'])->name('category.update');
    Route::post('/category/{id}/delete', [AdminController::class, 'deleteCategory'])->name('category.delete');

    // Multi-Domain Event Management (CloudPanel Support)
    Route::post('/events/{id}/domains', [AdminController::class, 'storeDomain'])->name('events.domains.store');
    Route::post('/domain/{id}/delete', [AdminController::class, 'deleteDomain'])->name('events.domains.delete');
    Route::post('/domain/{id}/set-primary', [AdminController::class, 'setPrimaryDomain'])->name('events.domains.set_primary');

    // Pengaturan Tripay & Mailketing
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [AdminController::class, 'saveSettings'])->name('settings.save');
    Route::post('/settings/test-email', [AdminController::class, 'testEmail'])->name('settings.test_email');
});
