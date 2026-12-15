<?php
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\StagePages;

Route::middleware(['web','auth','throttle:30,1,paywarr-monero-global:'])->group(function () {
    Route::get('/moneropay/checkout/{invoiceId}',[\Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePages::class,'index'])->whereNumber('invoiceId')->name('extensions.paywarr-moneropay.checkout');
    Route::get('/moneropay/status/{invoiceId}',[\Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePages::class,'status'])->whereNumber('invoiceId')->name('extensions.paywarr-moneropay.live-status');
    Route::get('/moneropay/config',[\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPages::class,'index'])->name('extensions.paywarr-moneropay.config');
    Route::post('/moneropay/config',[\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPages::class,'save'])->middleware('throttle:5,1,paywarr-monero-config:')->name('extensions.paywarr-moneropay.config-save');
    Route::post('/moneropay/config/test',[\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPages::class,'test'])->middleware('throttle:5,1,paywarr-monero-config:')->name('extensions.paywarr-moneropay.config-test');
    Route::get('/moneropay/stagenet',[StagePages::class,'index'])->name('extensions.paywarr-moneropay.stage');
    Route::get('/moneropay/stagenet/status/{order}',[StagePages::class,'status'])->name('extensions.paywarr-moneropay.status');
    Route::post('/moneropay/stagenet/connection',[StagePages::class,'connection'])->middleware('throttle:5,1,paywarr-monero-connection:')->name('extensions.paywarr-moneropay.connection');
    Route::post('/moneropay/stagenet/create',[StagePages::class,'create'])->middleware('throttle:5,1,paywarr-monero-create:')->name('extensions.paywarr-moneropay.create');
    Route::post('/moneropay/stagenet/create-fiat',[StagePages::class,'createFiat'])->middleware('throttle:5,1,paywarr-monero-create:')->name('extensions.paywarr-moneropay.create-fiat');
    Route::post('/moneropay/stagenet/refresh',[StagePages::class,'refresh'])->name('extensions.paywarr-moneropay.refresh');
});
