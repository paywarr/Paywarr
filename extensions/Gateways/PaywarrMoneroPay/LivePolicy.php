<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

final class LivePolicy
{
    public static function enabled(array $config,bool $deploymentEnabled): bool
    {
        return $deploymentEnabled && ($config['checkout_mode']??null)==='verified_auto';
    }

    public static function deploymentEnabled(): bool
    {
        return getenv('PAYWARR_MONEROPAY_LIVE_ENABLED')==='1';
    }
}
