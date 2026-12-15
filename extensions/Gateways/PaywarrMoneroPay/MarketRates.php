<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Optional public market-data source. Never sends order, wallet, customer or invoice data. */
final class MarketRates
{
    public static function configured(): bool
    {
        $key=getenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY');
        return is_string($key)&&preg_match('/\A[A-Za-z0-9_-]{1,256}\z/',$key)===1;
    }

    public static function quote(string $currency,string $price): array
    {
        if (!self::configured()) { throw new RuntimeException('Market rate feed not configured'); }
        try {
            $feed=Cache::remember('paywarr:moneropay:market-rates:v1',60,static function():array {
                $response=Http::withHeaders(['x-cg-demo-api-key'=>getenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY')])
                    ->acceptJson()->connectTimeout(3)->timeout(8)->withOptions(['allow_redirects'=>false])
                    ->get('https://api.coingecko.com/api/v3/simple/price',[
                        'ids'=>'monero','vs_currencies'=>'dkk,eur,usd','include_last_updated_at'=>'true','precision'=>'2',
                    ]);
                if (!$response->successful()||!is_array($response->json())) {
                    throw new RuntimeException('Rate feed unavailable');
                }
                return $response->json();
            });
            return FiatQuote::fromFeed($currency,$price,$feed,now()->timestamp);
        } catch (\Throwable) {
            throw new RuntimeException('Fresh XMR rate unavailable');
        }
    }
}
