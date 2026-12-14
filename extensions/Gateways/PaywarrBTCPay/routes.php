<?php
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Pages;

Route::middleware(['web','auth','throttle:60,1'])->group(function(){
    Route::get('/btcpay/checkout/{invoiceId}',[\Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPage::class,'btcpay'])->whereNumber('invoiceId')->name('extensions.paywarr-btcpay.checkout');
    Route::get('/btcpay/admin',[Pages::class,'index'])->name('extensions.paywarr-btcpay.admin');
    Route::post('/btcpay/admin/key',[Pages::class,'key'])->name('extensions.paywarr-btcpay.key');
    Route::post('/btcpay/admin/connection',[Pages::class,'connection'])->name('extensions.paywarr-btcpay.connection');
    Route::post('/btcpay/admin/test',[Pages::class,'testCheckout'])->name('extensions.paywarr-btcpay.test');
    Route::post('/btcpay/admin/refresh',[Pages::class,'refresh'])->name('extensions.paywarr-btcpay.refresh');
    Route::post('/btcpay/admin/approve',[Pages::class,'approve'])->name('extensions.paywarr-btcpay.approve');
});
