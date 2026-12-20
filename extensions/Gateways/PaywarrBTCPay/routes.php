<?php
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\CheckoutPages;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Pages;

// BTCPay signs its calls; they carry no session.
Route::post('/btcpay/webhook/{environment}',[CheckoutPages::class,'webhook'])->whereIn('environment',['live','test'])
    ->middleware('throttle:240,1,paywarr-btcpay-webhook:')->withoutMiddleware([VerifyCsrfToken::class])->name('extensions.paywarr-btcpay.webhook');
Route::middleware(['web','auth','throttle:60,1,paywarr-btcpay:'])->group(function(){
    Route::get('/btcpay/checkout/{order}',[CheckoutPages::class,'index'])->where('order','[a-z0-9-]{1,100}')->name('extensions.paywarr-btcpay.checkout');
    Route::get('/btcpay/checkout/{order}/status',[CheckoutPages::class,'status'])->where('order','[a-z0-9-]{1,100}')->name('extensions.paywarr-btcpay.status');
    Route::get('/btcpay/admin',[Pages::class,'index'])->name('extensions.paywarr-btcpay.admin');
    Route::post('/btcpay/admin/connection',[Pages::class,'connection'])->name('extensions.paywarr-btcpay.connection');
    Route::post('/btcpay/admin/refresh',[Pages::class,'refresh'])->name('extensions.paywarr-btcpay.refresh');
    Route::post('/btcpay/admin/approve',[Pages::class,'approve'])->name('extensions.paywarr-btcpay.approve');
});
