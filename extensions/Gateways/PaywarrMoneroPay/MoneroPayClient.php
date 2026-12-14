<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Closure;
use RuntimeException;
use Illuminate\Support\Facades\Http;

/** Receive-only client, deliberately limited to an isolated Stagenet deployment. */
final class MoneroPayClient
{
    public readonly string $url;

    public function __construct(string $url, private readonly Closure $transport)
    {
        $parts = parse_url($url);
        if (!filter_var($url,FILTER_VALIDATE_URL) || strlen($url)>512 ||
            preg_match('/[\x00-\x20\x7f\\\\]/',$url) || ($parts['scheme']??null)!=='https' ||
            empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) ||
            isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Invalid MoneroPay endpoint');
        }
        $this->url=rtrim($url,'/');
    }

    public static function configured(): self
    {
        $url=getenv('PAYWARR_MONEROPAY_STAGE_URL');
        $user=getenv('PAYWARR_MONEROPAY_STAGE_USER');
        $password=getenv('PAYWARR_MONEROPAY_STAGE_PASSWORD');
        if (!$url || !$user || !$password || str_contains($user,':') ||
            preg_match('/[\x00-\x1f\x7f]/',$user.$password)) {
            throw new RuntimeException('Private authenticated Stagenet endpoint required');
        }
        $base=rtrim($url,'/');
        return new self($base,static function(string $method,string $path,array $data)use($base,$user,$password): array {
            try {
                $request=Http::withBasicAuth($user,$password)->asJson()->acceptJson()
                    ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false]);
                $response=$method==='POST'?$request->post($base.$path,$data):$request->get($base.$path);
                if (!$response->successful() || !is_array($response->json())) {
                    throw new RuntimeException('Invalid provider response');
                }
                return $response->json();
            } catch (\Throwable) {
                throw new RuntimeException('MoneroPay Stagenet request failed');
            }
        });
    }

    public function healthy(): bool
    {
        $r=($this->transport)('GET','/health',[]);
        return ($r['status']??null)===200 && ($r['services']['walletrpc']??null)===true &&
            ($r['services']['postgresql']??null)===true;
    }

    /** Format/network prefilter; not a cryptographic checksum or wallet ownership proof. */
    public static function stageAddress(mixed $address): bool
    {
        return is_string($address) && preg_match('/\A7[1-9A-HJ-NP-Za-km-z]{94}\z/',$address)===1;
    }

    private static function order(string $order): void
    {
        if (!preg_match('/\Apw-xmr-stage-[a-f0-9]{32}\z/',$order)) {
            throw new RuntimeException('Invalid order');
        }
    }

    public function create(int $amount,string $order): array
    {
        AtomicAmount::parse(AtomicAmount::format($amount));
        self::order($order);
        $r=($this->transport)('POST','/receive',['amount'=>$amount,'description'=>$order]);
        if (!self::stageAddress($r['address']??null) || ($r['amount']??null)!==$amount ||
            ($r['description']??null)!==$order || !self::timestamp($r['created_at']??null)) {
            throw new RuntimeException('Unexpected Stagenet receipt');
        }
        return ['address'=>$r['address'],'created_at'=>$r['created_at']];
    }

    private static function timestamp(mixed $value): bool
    {
        return is_string($value) && strlen($value)<=64 &&
            preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,9})?(?:Z|[+-][0-9]{2}:[0-9]{2})\z/',$value)===1 &&
            strtotime($value)!==false;
    }

    public function receipt(string $address,string $order,int $amount,string $created): array
    {
        self::order($order);
        if (!self::stageAddress($address)) { throw new RuntimeException('Invalid Stagenet address'); }
        $r=($this->transport)('GET','/receive/'.$address,[]);
        if (($r['amount']['expected']??null)!==$amount || ($r['description']??null)!==$order ||
            ($r['created_at']??null)!==$created) {
            throw new RuntimeException('Receipt identity mismatch');
        }
        return $r;
    }
}
