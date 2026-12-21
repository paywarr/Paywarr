<?php
declare(strict_types=1);

use App\Models\Gateway;
use Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode;

// Use real persisted settings with deliberately misleading configurable names. No network calls.
(static function () {
    $flags=['PAYWARR_BTCPAY_LIVE_ENABLED','PAYWARR_BTCPAY_SANDBOX_ENABLED','PAYWARR_MONEROPAY_LIVE_ENABLED','PAYWARR_MONEROPAY_SANDBOX_ENABLED'];
    $previous=array_map('getenv',$flags);
    $btc=Gateway::query()->where('extension','PaywarrBTCPay')->firstOrFail();
    $xmr=Gateway::query()->where('extension','PaywarrMoneroPay')->firstOrFail();
    $original=[];
    foreach ([$btc,$xmr] as $g) {
        $original[$g->id]=[$g->name,$g->enabled,$g->settings()->where('key','checkout_mode')->firstOrFail()->value];
        $g->update(['name'=>'Real money mainnet','enabled'=>true]);
    }
    $mode=static function(Gateway $g,string $value): void {
        $g->settings()->where('key','checkout_mode')->update(['value'=>$value]);
    };
    $check=static function(Gateway $g,string $expected,string $label,string $effect): void {
        $d=GatewayMode::describe($g->fresh());
        checkCrypto($d!==null&&$d['mode']===$expected&&$d['label']===$label&&$d['effect']===$effect,'misleading network selector identity');
    };
    try {
        foreach ($flags as $flag) { putenv($flag.'=0'); }
        foreach (['disabled','legacy','sandbox','mainnet'] as $value) {
            $mode($btc,$value);
            $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
        }
        foreach (['disabled','legacy','sandbox','verified_auto'] as $value) {
            $mode($xmr,$value);
            $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        }
        $mode($btc,'testnet');
        $check($btc,'testnet','Bitcoin (BTC) — Testnet','Test coins only. Does not pay the invoice.');
        $mode($btc,'sandbox'); $mode($xmr,'sandbox');
        putenv($flags[1].'=1'); putenv($flags[3].'=1');
        $check($btc,'sandbox','Bitcoin (BTC) — Testnet sandbox','Test coins only. Pays the invoice and activates test services.');
        $check($xmr,'sandbox','Monero (XMR) — Stagenet sandbox','Test coins only. Pays the invoice and activates test services.');
        putenv($flags[0].'=1'); putenv($flags[2].'=1');
        $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
        $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        $mode($btc,'mainnet'); $mode($xmr,'verified_auto');
        $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
        $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        putenv($flags[1].'=0'); putenv($flags[3].'=0');
        $check($btc,'mainnet','Bitcoin (BTC) — Mainnet','Real Bitcoin. Pays the invoice.');
        $check($xmr,'mainnet','Monero (XMR) — Mainnet','Real Monero. Pays the invoice after independent verification.');
        $btc->update(['enabled'=>false]); $xmr->update(['enabled'=>false]);
        $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
        $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        checkCrypto(GatewayMode::describe(new Gateway(['extension'=>'PayPal_IPN','name'=>'Card']))===null,'ordinary gateway changed');
    } finally {
        foreach ([$btc,$xmr] as $g) {
            [$name,$enabled,$value]=$original[$g->id];
            $g->update(['name'=>$name,'enabled'=>$enabled]); $mode($g,$value);
        }
        foreach ($flags as $i=>$flag) { putenv($previous[$i]===false?$flag:$flag.'='.$previous[$i]); }
    }
})();
echo "CRYPTO-GATEWAY-MODES-INTEGRATION-OK\n";
