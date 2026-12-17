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
        $this->url=ConfigPolicy::endpoint($url,$network,ConfigPolicy::httpHosts());
    }

    public static function configured(string $network='stagenet'): self
    {
        $values=ConfigStore::values($network);
        $url=$values['URL']; $user=$values['USER']; $password=$values['PASSWORD'];
        $other=ConfigStore::values($network==='mainnet'?'stagenet':'mainnet')['URL'];
        if ($url&&$other&&rtrim($url,'/')===rtrim($other,'/')) { throw new RuntimeException('Separate MoneroPay deployments required'); }
        $base=ConfigPolicy::endpoint($url,$network,ConfigPolicy::httpHosts());
        $localHttp=$network==='stagenet'&&str_starts_with($base,'http://');
        if ((!$localHttp&&(!$user||!$password))||(($user==='')!==($password===''))||str_contains($user,':')||
            preg_match('/[\x00-\x1f\x7f]/',$user.$password)) {
            throw new RuntimeException('Private authenticated MoneroPay endpoint required');
        }
        return new self($base,static function(string $method,string $path,array $data)use($base,$user,$password): array {
            try {
                $request=Http::asJson()->acceptJson()
                    ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false]);
                if ($user!=='') { $request=$request->withBasicAuth($user,$password); }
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

    /** RFC3339 instant with the original nanoseconds preserved (no float conversion). */
    private static function timestampParts(mixed $value): ?array
    {
        if (!is_string($value)||strlen($value)>64||
            !preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2})(?:\.([0-9]{1,9}))?(Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])\z/',$value,$m)) {
            return null;
        }
        $whole=$m[1].($m[3]==='Z'?'+00:00':$m[3]);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$whole);
        if ($date===false||$date->format('Y-m-d\TH:i:sP')!==$whole) { return null; }
        return [$date->getTimestamp(),str_pad($m[2],9,'0')];
    }

    private static function timestamp(mixed $value): bool
    {
        return self::timestampParts($value)!==null;
    }

    private static function sameTimestamp(string $created,mixed $received): bool
    {
        $a=self::timestampParts($created);
        $b=self::timestampParts($received);
        if ($a===null||$b===null||$a[0]!==$b[0]) { return false; }
        // Go POST /receive may include nanoseconds; PostgreSQL persists microseconds.
        // Accept only the exact instant or the exact truncation of the stored instant.
        return $a[1]===$b[1]||$b[1]===substr($a[1],0,6).'000';
    }

    public function receipt(string $address,string $order,int $amount,string $created): array
    {
        $this->order($order);
        if (!$this->address($address)) { throw new RuntimeException('Invalid receiving address'); }
        $r=($this->transport)('GET','/receive/'.$address,[]);
        if (($r['amount']['expected']??null)!==$amount || ($r['description']??null)!==$order ||
            !self::sameTimestamp($created,$r['created_at']??null)) {
            throw new RuntimeException('Receipt identity mismatch');
        }
        // MoneroPay marshals a nil Go slice as null when no transfers exist.
        // Missing keys or a claimed payment with null transactions remain invalid.
        if (array_key_exists('transactions',$r)&&$r['transactions']===null&&
            ($r['complete']??null)===false&&($r['amount']['covered']['total']??null)===0&&
            ($r['amount']['covered']['unlocked']??null)===0) {
            $r['transactions']=[];
        }
        return $r;
    }
}
