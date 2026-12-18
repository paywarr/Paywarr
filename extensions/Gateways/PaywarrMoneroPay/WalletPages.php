<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;

final class WalletPages
{
    private function authorize(string $network): void
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user())&&Schema::hasTable('paywarr_monero_config')&&
            in_array($network,['stagenet','mainnet'],true),404);
    }

    public function index(string $network)
    {
        $this->authorize($network);
        return response()->view('layouts.app',[
            'slot'=>new HtmlString(view('paywarr-moneropay::wallet',['network'=>$network])->render()),
            'title'=>__('MoneroPay wallet'),'sidebar'=>true,
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function status(string $network)
    {
        $this->authorize($network);
        $data=RateLimiter::attempt('paywarr:monero-wallet-overview:'.$network.':'.Auth::id(),3,
            static function()use($network):array {
                try {
                    return ['available'=>true,'checked_at'=>now()->toIso8601String()]+WalletRpc::configured($network)->overview();
                } catch (\Throwable) {
                    // Never disclose endpoints, credentials or misleading zero balances.
                    return ['available'=>false,'network'=>$network];
                }
            },60);
        if ($data===false) { $data=['available'=>false,'network'=>$network]; }
        return response()->json($data,$data['available']?200:503)
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
