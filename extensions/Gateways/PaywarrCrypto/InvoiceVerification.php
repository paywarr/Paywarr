<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

/** Checks a trusted API response against a previously persisted payment attempt. */
final class InvoiceVerification
{
    public static function matches(array $expected, array $remote): bool
    {
        if (($remote['status'] ?? null) !== 'complete') {
            return false;
        }
        foreach (['id', 'store_id', 'order_id', 'currency'] as $field) {
            $value = $expected[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || ($remote[$field] ?? null) !== $value) {
                return false;
            }
        }
        if (!preg_match('/\A[A-Z]{3}\z/', $expected['currency'])) {
            return false;
        }
        $price = self::decimal($expected['price'] ?? null);
        return $price !== null && $price !== '0' && $price === self::decimal($remote['price'] ?? null);
    }

    private static function decimal(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 80 || !preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/', $value)) {
            return null;
        }
        $parts = explode('.', $value, 2);
        $integer = ltrim($parts[0], '0');
        $fraction = rtrim($parts[1] ?? '', '0');
        return ($integer === '' ? '0' : $integer) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
