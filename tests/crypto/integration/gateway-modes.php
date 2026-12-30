<?php
declare(strict_types=1);

use App\Models\Gateway;
use Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode;

// Use real persisted settings with deliberately misleading configurable names. No network calls.
(static function () {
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
        foreach (['disabled','legacy'] as $value) {
            $mode($btc,$value); $mode($xmr,$value);
            $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
            $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        }
        $mode($btc,'testnet');
        $check($btc,'testnet','Bitcoin (BTC) — Testnet','Test coins only. Does not pay the invoice.');
        $mode($btc,'sandbox'); $mode($xmr,'sandbox');
        $check($btc,'sandbox','Bitcoin (BTC) — Testnet sandbox','Test coins only. Pays the invoice and activates test services.');
        $check($xmr,'sandbox','Monero (XMR) — Stagenet sandbox','Test coins only. Pays the invoice and activates test services.');
        $mode($btc,'mainnet'); $mode($xmr,'verified_auto');
        $check($btc,'mainnet','Bitcoin (BTC) — Mainnet','Real Bitcoin. Pays the invoice.');
        $check($xmr,'mainnet','Monero (XMR) — Mainnet','Real Monero. Pays the invoice after independent verification.');

        // The update that removed the environment variables: only what already worked stays on.
        $update=require '/app/extensions/Gateways/PaywarrCrypto/migrations/2026_12_30_000005_drop_checkout_switches.php';
        foreach ([[$btc,'PAYWARR_BTCPAY','mainnet'],[$xmr,'PAYWARR_MONEROPAY','verified_auto']] as [$g,$name,$real]) {
            foreach ([['','',''],['1','',$real],['','1','sandbox'],['1','1','']] as [$live,$sandbox,$kept]) {
                putenv($name.'_LIVE_ENABLED='.$live); putenv($name.'_SANDBOX_ENABLED='.$sandbox);
                foreach ([$real,'sandbox'] as $chosen) {
                    $mode($g,$chosen); $update->up();
                    checkCrypto($g->settings()->where('key','checkout_mode')->value('value')===($chosen===$kept?$chosen:'disabled'),'update changed what a shop accepts: '.$name.' '.$chosen);
                }
            }
            putenv($name.'_LIVE_ENABLED'); putenv($name.'_SANDBOX_ENABLED');
        }
        $mode($btc,'mainnet'); $mode($xmr,'verified_auto');
        $btc->update(['enabled'=>false]); $xmr->update(['enabled'=>false]);
        $check($btc,'disabled','Bitcoin (BTC) — Checkout disabled','Not available for invoice payment.');
        $check($xmr,'disabled','Monero (XMR) — Checkout disabled','Not available for invoice payment.');
        checkCrypto(GatewayMode::describe(new Gateway(['extension'=>'PayPal_IPN','name'=>'Card']))===null,'ordinary gateway changed');
    } finally {
        foreach ([$btc,$xmr] as $g) {
            [$name,$enabled,$value]=$original[$g->id];
            $g->update(['name'=>$name,'enabled'=>$enabled]); $mode($g,$value);
        }
    }
})();
echo "CRYPTO-GATEWAY-MODES-INTEGRATION-OK\n";
