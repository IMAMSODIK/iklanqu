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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/midtrans/callback', [KampanyeIklanController::class, 'callback']);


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
| Iklan, pembayaran, verifikasi: butuh Bearer token Sanctum.
*/
Route::prefix('v1')->group(function () {
    // --- Auth (email + password, issue Sanctum token) ---
    Route::post('/auth/register', [ApiAuth::class, 'register']);
    Route::post('/auth/login', [ApiAuth::class, 'login']);

    // --- Katalog publik: daftar lokasi board ---
    Route::get('/lokasi', [ApiLokasi::class, 'index']);
    Route::get('/lokasi/{id}', [ApiLokasi::class, 'show']);

    // --- Katalog publik: daftar board + biaya sewa harian ---
    Route::get('/boards', [ApiBoard::class, 'index']);
    Route::get('/boards/{id}', [ApiBoard::class, 'show']);
    Route::get('/boards/{id}/availability', [ApiBoard::class, 'availability']);

    // --- Estimasi biaya (publik) ---
    Route::post('/pricing/estimate', [ApiPricing::class, 'estimate']);

    // --- Butuh login (Bearer token) ---
    Route::middleware('auth:sanctum')->group(function () {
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