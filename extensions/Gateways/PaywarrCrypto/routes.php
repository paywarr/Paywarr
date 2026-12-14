<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayRuntime;

// A callback is only a wake-up hint. Never use its payload or credit an invoice here.
Route::post('/extensions/paywarr-crypto/notify/{orderId}', static function (string $orderId) {
    GatewayRuntime::notify($orderId);
    return response()->noContent();
})->where('orderId', '[A-Za-z0-9_-]{1,128}')
    ->middleware(['signed', 'throttle:30,1'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('extensions.paywarr-crypto.notify');


use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;
use Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxPages;

Route::middleware(['web', 'auth', 'throttle:60,1'])->group(function () {
    Route::get('/crypto/history', [CryptoPages::class, 'history'])->name('extensions.paywarr-crypto.history');
    Route::get('/crypto/admin', [CryptoPages::class, 'admin'])->name('extensions.paywarr-crypto.admin');
    Route::post('/crypto/admin/token', [CryptoPages::class, 'token'])->name('extensions.paywarr-crypto.token');
    Route::post('/crypto/admin/test', [CryptoPages::class, 'test'])->name('extensions.paywarr-crypto.test');
    Route::post('/crypto/admin/approve', [CryptoPages::class, 'approve'])->name('extensions.paywarr-crypto.approve');
    Route::get('/crypto/admin/sandbox', [SandboxPages::class, 'index'])->name('extensions.paywarr-crypto.sandbox');
    Route::post('/crypto/admin/sandbox', [SandboxPages::class, 'create'])->name('extensions.paywarr-crypto.sandbox.create');
    Route::get('/crypto/admin/sandbox/{reference}', [SandboxPages::class, 'show'])->where('reference', 'sandbox-[a-f0-9]{32}')->name('extensions.paywarr-crypto.sandbox.show');
    Route::post('/crypto/admin/sandbox/{reference}', [SandboxPages::class, 'simulate'])->where('reference', 'sandbox-[a-f0-9]{32}')->name('extensions.paywarr-crypto.sandbox.simulate');
});
