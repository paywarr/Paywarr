<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use InvalidArgumentException;

final class CheckoutPolicy
{
    public static function enabled(array $config): bool
    {
        return in_array($config['checkout_mode'] ?? null, ['manual_review', 'bitcoin_auto'], true);
    }

    /** Paymenter 1.5.9 stores invoice transactions with two decimal places. */
    public static function quote(string $currency, mixed $amount): array
    {
        if (!in_array($currency, ['DKK', 'EUR', 'USD', 'GBP', 'SEK', 'NOK', 'CHF', 'CAD', 'AUD'], true)) {
            throw new InvalidArgumentException('Unsupported invoice currency');
        }
        if (is_string($amount)) {
            if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $amount)) {
                throw new InvalidArgumentException('Invalid invoice amount');
            }
            $amount = (float) $amount;
        }
        if ((!is_int($amount) && !is_float($amount)) || !is_finite((float) $amount) ||
            $amount <= 0 || $amount > 99999999.99 ||
            abs($amount - round($amount, 2)) > 0.0000001) {
            throw new InvalidArgumentException('Invalid invoice amount');
        }
        return ['currency' => $currency, 'price' => number_format($amount, 2, '.', '')];
    }
}
