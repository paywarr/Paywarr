<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Closure;
use RuntimeException;
use Illuminate\Support\Facades\Http;

/** Receive-only client with explicitly separate mainnet and Stagenet configurations. */
final class MoneroPayClient
{
    public readonly string $url;

    public function __construct(string $url, private readonly Closure $transport, public readonly string $network='stagenet')
    {
        if (!in_array($network,['stagenet','mainnet'],true)) { throw new RuntimeException('Invalid network'); }
        $parts = parse_url($url);
        if (!filter_var($url,FILTER_VALIDATE_URL) || strlen($url)>512 ||
            preg_match('/[\x00-\x20\x7f\\\\]/',$url) || ($parts['scheme']??null)!=='https' ||
            empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) ||
            isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Invalid MoneroPay endpoint');
        }
        $this->url=rtrim($url,'/');
    }

    public static function configured(string $network='stagenet'): self
    {
        $prefix=match($network){'stagenet'=>'PAYWARR_MONEROPAY_STAGE_','mainnet'=>'PAYWARR_MONEROPAY_LIVE_',default=>throw new RuntimeException('Invalid network')};
        $url=getenv($prefix.'URL');
        $user=getenv($prefix.'USER');
        $password=getenv($prefix.'PASSWORD');
        $other=getenv(($network==='mainnet'?'PAYWARR_MONEROPAY_STAGE_':'PAYWARR_MONEROPAY_LIVE_').'URL');
        if ($url&&$other&&rtrim($url,'/')===rtrim($other,'/')) { throw new RuntimeException('Separate MoneroPay deployments required'); }
        if (!$url || !$user || !$password || str_contains($user,':') ||
            preg_match('/[\x00-\x1f\x7f]/',$user.$password)) {
            throw new RuntimeException('Private authenticated MoneroPay endpoint required');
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
                throw new RuntimeException('MoneroPay receive request failed');
            }
        },$network);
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

    public function address(mixed $address): bool
    {
        return $this->network==='stagenet'?self::stageAddress($address):is_string($address)&&preg_match('/\A8[1-9A-HJ-NP-Za-km-z]{94}\z/',$address)===1;
    }

    private function order(string $order): void
    {
        if (!preg_match('/\Apw-xmr-'.($this->network==='stagenet'?'stage':'live').'-[a-f0-9]{32}\z/',$order)) {
            throw new RuntimeException('Invalid order');
        }
    }

    public function create(int $amount,string $order): array
    {
        AtomicAmount::parse(AtomicAmount::format($amount));
        $this->order($order);
        $r=($this->transport)('POST','/receive',['amount'=>$amount,'description'=>$order]);
        if (!$this->address($r['address']??null) || ($r['amount']??null)!==$amount ||
            ($r['description']??null)!==$order || !self::timestamp($r['created_at']??null)) {
            throw new RuntimeException('Unexpected MoneroPay receipt');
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
        $this->order($order);
        if (!$this->address($address)) { throw new RuntimeException('Invalid receiving address'); }
        $r=($this->transport)('GET','/receive/'.$address,[]);
        if (($r['amount']['expected']??null)!==$amount || ($r['description']??null)!==$order ||
            ($r['created_at']??null)!==$created) {
            throw new RuntimeException('Receipt identity mismatch');
        }
        return $r;
    }
}
