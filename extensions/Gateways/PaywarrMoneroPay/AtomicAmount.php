<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use InvalidArgumentException;

final class AtomicAmount
{
    private const SCALE = 1000000000000;
    private const MAX = 100000000000000;

    public static function parse(string $value): int
    {
        if (!preg_match('/\A(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,12}))?\z/', $value, $m)) {
            throw new InvalidArgumentException('Invalid XMR amount');
        }
        $amount = (int)$m[1] * self::SCALE + (int)str_pad($m[2] ?? '', 12, '0');
        if ($amount <= 0 || $amount > self::MAX) {
            throw new InvalidArgumentException('XMR amount outside supported range');
        }
        return $amount;
    }

    public static function format(int $amount): string
    {
        if ($amount < 0 || $amount > self::MAX) {
            throw new InvalidArgumentException('Invalid atomic amount');
        }
        $fraction = rtrim(str_pad((string)($amount % self::SCALE), 12, '0', STR_PAD_LEFT), '0');
        return (string)intdiv($amount, self::SCALE) . ($fraction === '' ? '' : '.'.$fraction);
    }
}
