<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use InvalidArgumentException;

final class InvoiceQuote
{
    /** Paymenter uses two-decimal native invoice amounts. */
    public static function quote(string $currency,mixed $amount): array
    {
        if (!in_array($currency,FiatQuote::CURRENCIES,true)) { throw new InvalidArgumentException('Unsupported invoice currency'); }
        if (is_string($amount)) {
            if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/',$amount)) {
                throw new InvalidArgumentException('Invalid invoice amount');
            }
            $amount=(float)$amount;
        }
        if ((!is_int($amount)&&!is_float($amount))||!is_finite((float)$amount)||$amount<=0||$amount>99999999.99||
            abs($amount-round($amount,2))>0.0000001) { throw new InvalidArgumentException('Invalid invoice amount'); }
        return ['currency'=>$currency,'price'=>number_format($amount,2,'.','')];
    }
}
