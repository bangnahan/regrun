<?php

use App\Http\Middleware\EnsureAdminRole;
use App\Mcp\Servers\JelatixServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| Server MCP jelatix
|--------------------------------------------------------------------------
| Endpoint HTTP untuk klien AI (claude.ai dll). Dilindungi OAuth 2.1 via
| Laravel Passport: klien mendaftar sendiri (dynamic client registration),
| lalu pengguna menyetujui akses lewat layar otorisasi (resources/views/mcp).
|
| - Mcp::oauthRoutes() mendaftarkan rute discovery + registrasi klien OAuth,
|   dibatasi throttle agar pendaftaran klien tidak disalahgunakan.
| - Server MCP dilindungi middleware auth:api (TokenGuard Passport) dan
|   EnsureAdminRole, sama seperti panel /admin.
*/
Route::middleware('throttle:20,1')->group(function () {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp/jelatix', JelatixServer::class)
    ->middleware(['auth:api', EnsureAdminRole::class, 'throttle:60,1']);
