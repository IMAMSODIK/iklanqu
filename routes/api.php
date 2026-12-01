<?php

use App\Http\Controllers\Api\V1\AuthController as ApiAuth;
use App\Http\Controllers\Api\V1\BoardController as ApiBoard;
use App\Http\Controllers\Api\V1\KampanyeController as ApiKampanye;
use App\Http\Controllers\Api\V1\LokasiController as ApiLokasi;
use App\Http\Controllers\Api\V1\PaymentController as ApiPayment;
use App\Http\Controllers\Api\V1\PricingController as ApiPricing;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\KampanyeIklanController;
use App\Http\Controllers\Partner\V1\IklanController as PartnerIklan;
use App\Http\Controllers\Partner\V1\SettlementController as PartnerSettlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/midtrans/callback', [KampanyeIklanController::class, 'callback'])
    ->middleware('throttle:60,1'); // webhook server-to-server Midtrans


Route::prefix('device')->middleware('device.auth')->group(function () {
    Route::get('/sync', [DeviceController::class, 'sync']);
    Route::post('/heartbeat', [DeviceController::class, 'heartbeat']);
    Route::post('/impressions/batch', [DeviceController::class, 'uploadImpressions']);
});

Route::get('/asset/{asset_id}', [AssetController::class, 'download'])->name('asset.download');

/*
|--------------------------------------------------------------------------
| Public Partner API v1 — untuk aplikasi pihak ketiga
|--------------------------------------------------------------------------
| Base URL: {APP_URL}/api/v1
| Katalog lokasi & board + estimasi biaya: publik (tanpa token).
| Iklan, pembayaran, verifikasi: butuh Bearer token Sanctum (30 hari).
|
| Rate limit (anti brute-force & spam, per IP):
| - login/register      : 10x/menit
| - katalog publik      : 120x/menit
| - endpoint login (🔒) : 120x/menit
*/
Route::prefix('v1')->group(function () {
    // --- Auth (email + password, issue Sanctum token) ---
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/auth/register', [ApiAuth::class, 'register']);
        Route::post('/auth/login', [ApiAuth::class, 'login']);
    });

    // --- Katalog publik: daftar lokasi board ---
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/lokasi', [ApiLokasi::class, 'index']);
        Route::get('/lokasi/{id}', [ApiLokasi::class, 'show']);

        // --- Katalog publik: daftar board + biaya sewa harian ---
        Route::get('/boards', [ApiBoard::class, 'index']);
        Route::get('/boards/{id}', [ApiBoard::class, 'show']);
        Route::get('/boards/{id}/availability', [ApiBoard::class, 'availability']);

        // --- Estimasi biaya (publik) ---
        Route::post('/pricing/estimate', [ApiPricing::class, 'estimate']);
    });

    // --- Butuh login (Bearer token) ---
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('/auth/me', [ApiAuth::class, 'me']);
        Route::post('/auth/logout', [ApiAuth::class, 'logout']);

        // Iklan: list, buat/daftarkan, detail, status verifikasi, statistik tayang
        Route::get('/iklan', [ApiKampanye::class, 'index']);
        Route::post('/iklan', [ApiKampanye::class, 'store']);
        Route::get('/iklan/{id}', [ApiKampanye::class, 'show']);
        Route::get('/iklan/{id}/verifikasi', [ApiKampanye::class, 'verificationStatus']);
        Route::get('/iklan/{id}/stats', [ApiKampanye::class, 'stats']);

        // Pembayaran: history + detail + generate snap token ulang
        Route::get('/payments', [ApiPayment::class, 'index']);
        Route::get('/payments/{invoice}', [ApiPayment::class, 'show']);
        Route::post('/iklan/{id}/pay', [ApiPayment::class, 'repay']);
    });
});

/*
|--------------------------------------------------------------------------
| Partner Prepaid API v1 — server-to-server (HMAC, tanpa Midtrans IklanKu)
|--------------------------------------------------------------------------
| Base URL: {APP_URL}/api/partner/v1
*/
Route::prefix('partner/v1')->middleware(['partner.signed'])->group(function () {
    Route::get('/ping', [PartnerSettlement::class, 'ping']);
    Route::post('/iklan', [PartnerIklan::class, 'store']);
    Route::get('/iklan/{partner_ref}', [PartnerIklan::class, 'show']);
    Route::post('/iklan/{partner_ref}/batal', [PartnerIklan::class, 'cancel']);
    Route::get('/settlements', [PartnerSettlement::class, 'index']);
    Route::get('/settlements/{invoice_number}', [PartnerSettlement::class, 'show'])->where('invoice_number', '.*');
    Route::post('/settlements/{invoice_number}/bukti-bayar', [PartnerSettlement::class, 'buktiBayar'])->where('invoice_number', '.*');
});