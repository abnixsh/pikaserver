<?php

use App\Http\Controllers\Api\v1\BanLicense;
use App\Http\Controllers\Api\v1\CheckLicense;
use App\Http\Controllers\Api\v1\StarkLicenseController;
use App\Http\Controllers\Api\v1\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Legacy compatible endpoints
Route::post('/check-license', [CheckLicense::class, 'checkLicense']);
Route::post('/ban-license', [BanLicense::class, 'banLicense']);

// Stark Device Enrollment & Challenge-Response License System v1
Route::prefix('v1/license')->group(function () {
    Route::post('/challenge', [StarkLicenseController::class, 'challenge']);
    Route::post('/activate', [StarkLicenseController::class, 'activate']);
    Route::post('/verify', [StarkLicenseController::class, 'verify']);
    Route::post('/auth', [StarkLicenseController::class, 'auth']);
    Route::post('/status', [StarkLicenseController::class, 'status']);
    Route::post('/reset-request', [StarkLicenseController::class, 'requestReset']);
});

// Telegram Bot Webhook (Hostinger shared-hosting compatible)
Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handle'])->name('telegram.webhook');
