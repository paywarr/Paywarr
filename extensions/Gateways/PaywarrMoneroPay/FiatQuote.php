<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use InvalidArgumentException;

final class FiatQuote
{
    public const CURRENCIES=['DKK','EUR','USD'];

    /** Exact integer conversion after rounding the external market rate to minor units. */
    public static function fromFeed(string $currency,string $price,array $feed,int $now): array
    {
        if (!in_array($currency,self::CURRENCIES,true) || !preg_match('/\A(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/',$price,$m)) {
            throw new InvalidArgumentException('Invalid fiat amount');
        }
        $cents=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        $rate=$feed['monero'][strtolower($currency)]??null;
        $at=$feed['monero']['last_updated_at']??null;
        if ($cents<=0 || !is_int($at) || $at<$now-300 || $at>$now+15 ||
            (!is_int($rate)&&!is_float($rate)) || !is_finite((float)$rate) || $rate<0.01 || $rate>1000000) {
            throw new InvalidArgumentException('Missing, stale or invalid market rate');
        }
        $rateCents=(int)round($rate*100,0,PHP_ROUND_HALF_UP);
        // Long division avoids a 64-bit overflow from multiplying cents by 10^12.
        $whole=intdiv($cents,$rateCents);
        if ($whole>100) { throw new InvalidArgumentException('Quote exceeds 100 XMR'); }
        $atomic=$whole;
        $remainder=$cents%$rateCents;
        for ($i=0;$i<12;$i++) {
            $remainder*=10;
            $atomic=$atomic*10+intdiv($remainder,$rateCents);
            $remainder%=$rateCents;
        }
        if ($remainder!==0) { $atomic++; }
        AtomicAmount::format($atomic);
        if ($atomic<=0) { throw new InvalidArgumentException('Zero quote'); }
        return [
            'currency'=>$currency,'fiat_price'=>self::minorFormat($cents),
            'rate'=>self::minorFormat($rateCents),'rate_at'=>$at,
            'atomic_amount'=>$atomic,'expires_at'=>$now+3600,
        ];
    }

    private static function minorFormat(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
