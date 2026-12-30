<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

final class LivePolicy
{
    /** The network chosen on the gateway. Anything unknown is off. */
    public static function network(array $config): ?string
    {
        return match ($config['checkout_mode']??null) { 'verified_auto'=>'mainnet','sandbox'=>'stagenet',default=>null };
    }
}
