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
        return getenv('PAYWARR_MONEROPAY_LIVE_ENABLED')==='1' && getenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED')!=='1';
    }
    public static function sandboxDeploymentEnabled(): bool
    {
        return getenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED')==='1' && getenv('PAYWARR_MONEROPAY_LIVE_ENABLED')!=='1';
    }

    /** Explicitly opt in to exactly one network. Both switches on means neither is active. */
    public static function network(array $config): ?string
    {
        if (self::enabled($config,self::deploymentEnabled())) { return 'mainnet'; }
        if (($config['checkout_mode']??null)==='sandbox'&&self::sandboxDeploymentEnabled()) { return 'stagenet'; }
        return null;
    }
}
