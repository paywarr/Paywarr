<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Models\Gateway;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePolicy;

/** Human-readable deployment/network identity, not a payment authorization. */
final class GatewayMode
{
    /** @return array{coin:string,mode:string,label:string,effect:string}|null */
    public static function describe(Gateway $gateway): ?array
    {
        $coin=match ($gateway->extension) {
            'PaywarrBTCPay'=>'BTC', 'PaywarrMoneroPay'=>'XMR', default=>null,
        };
        if ($coin===null) { return null; }
        $mode='disabled';
        try {
            // Only inspect the checkout mode, not the gateway's display name or credentials.
            $config=['checkout_mode'=>$gateway->settings->firstWhere('key','checkout_mode')?->value];
            if ($gateway->enabled) {
                if ($coin==='BTC') {
                    $mode=match (Runtime::mode($config)) {
                        'live'=>'mainnet',
                        'test'=>Runtime::settles($config,'test')?'sandbox':'testnet',
                        default=>'disabled',
                    };
                } else {
                    $mode=match (LivePolicy::network($config)) {
                        'mainnet'=>'mainnet','stagenet'=>'sandbox',default=>'disabled',
                    };
                }
            }
        } catch (\Throwable) { /* Unreadable/legacy settings are never presented as live. */ }
        [$label,$effect]=match ([$coin,$mode]) {
            ['BTC','mainnet']=>[__('Bitcoin (BTC) — Mainnet'),__('Real Bitcoin. Pays the invoice.')],
            ['BTC','testnet']=>[__('Bitcoin (BTC) — Testnet'),__('Test coins only. Does not pay the invoice.')],
            ['BTC','sandbox']=>[__('Bitcoin (BTC) — Testnet sandbox'),__('Test coins only. Pays the invoice and activates test services.')],
            ['XMR','mainnet']=>[__('Monero (XMR) — Mainnet'),__('Real Monero. Pays the invoice after independent verification.')],
            ['XMR','sandbox']=>[__('Monero (XMR) — Stagenet sandbox'),__('Test coins only. Pays the invoice and activates test services.')],
            default=>[$coin==='BTC'?__('Bitcoin (BTC) — Checkout disabled'):__('Monero (XMR) — Checkout disabled'),__('Not available for invoice payment.')],
        };
        return compact('coin','mode','label','effect');
    }
}
