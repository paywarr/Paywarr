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
