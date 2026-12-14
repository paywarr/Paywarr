<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;

require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/CheckoutPolicy.php';

cryptoCheck(!CheckoutPolicy::enabled([]), 'gateway disabled by default');
cryptoCheck(!CheckoutPolicy::enabled(['checkout_mode' => 'disabled']), 'explicit disable');
cryptoCheck(CheckoutPolicy::enabled(['checkout_mode' => 'manual_review']), 'explicit opt-in');
cryptoCheck(CheckoutPolicy::enabled(['checkout_mode' => 'bitcoin_auto']), 'explicit automatic opt-in');
cryptoCheck(!CheckoutPolicy::enabled(['checkout_mode' => true]), 'unknown mode fails closed');
cryptoCheck(CheckoutPolicy::quote('DKK', 99.0) === ['currency' => 'DKK', 'price' => '99.00'], 'Paymenter amount conversion');
cryptoCheck(CheckoutPolicy::quote('EUR', '12.30')['price'] === '12.30', 'preserve minor units');
foreach ([['JPY', 100], ['DKK', '1.234'], ['DKK', -1], ['DKK', 0], ['DKK', INF], ['DKK', '1e2'], ['DKK', '99999999999.00']] as [$currency, $amount]) {
    cryptoReject(fn () => CheckoutPolicy::quote($currency, $amount), 'reject unsupported invoice amount');
}
echo "Crypto native checkout policy passed\n";
