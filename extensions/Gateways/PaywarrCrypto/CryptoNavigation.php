<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\PaywarrBTCPay;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaywarrMoneroPay;

final class CryptoNavigation
{
    /** Both gateways may boot independently; register one listener per application. */
    public static function register(): void
    {
        if (app()->bound(self::class)) { return; }
        app()->instance(self::class,new self());
        Event::listen('navigation.dashboard',static fn()=>self::item());
    }

    public static function item(): array
    {
        $children=[];
        if (Route::has('extensions.paywarr-btcpay.admin')) {
            $bitcoin=PaywarrBTCPay::staffNavigation();
            if ($bitcoin['condition']) {
                $children[]= ['name'=>$bitcoin['name'],'route'=>$bitcoin['route'],'spa'=>false];
            }
        }
        if (Route::has('extensions.paywarr-moneropay.wallet')&&Route::has('extensions.paywarr-moneropay.stage')) {
            $monero=PaywarrMoneroPay::staffNavigation();
            if ($monero['condition']) { $children=array_merge($children,$monero['children']); }
        }
        if ($children===[]) { return []; }
        return ['name'=>__('Crypto payments'),'icon'=>'ri-wallet-3','priority'=>28,
            'paywarr_section'=>'admin','children'=>$children];
    }
}
