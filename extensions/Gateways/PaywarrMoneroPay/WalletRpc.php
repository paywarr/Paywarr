<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Closure;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The proxy must expose only the allowlisted methods and a dedicated view-only wallet. */
final class WalletRpc
{
    public function __construct(
        public readonly string $network,
        private readonly string $primary,
        private readonly Closure $wallet,
        private readonly Closure $daemon,
        public readonly string $identity=''
    ) {
        $prefix=match($network){'stagenet'=>'5','mainnet'=>'4',default=>throw new RuntimeException('Invalid network')};
        if (!preg_match('/\A'.$prefix.'[1-9A-HJ-NP-Za-km-z]{94}\z/',$primary)) {
            throw new RuntimeException('Invalid pinned primary address');
        }
    }

    private static function endpoint(string $key): string
    {
        $url=getenv($key);
        if (!is_string($url)||strlen($url)>512||!filter_var($url,FILTER_VALIDATE_URL)||
            preg_match('/[\x00-\x20\x7f\\\\]/',$url)) { throw new RuntimeException('Invalid private RPC endpoint'); }
        $parts=parse_url($url);
        if (($parts['scheme']??null)!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||
            isset($parts['query'])||isset($parts['fragment'])) { throw new RuntimeException('HTTPS RPC required'); }
        return rtrim($url,'/');
    }

    public static function configured(string $network='stagenet'): self
    {
        $prefix=match($network){'stagenet'=>'PAYWARR_MONEROPAY_STAGE_','mainnet'=>'PAYWARR_MONEROPAY_LIVE_',default=>throw new RuntimeException('Invalid network')};
        $wallet=self::endpoint($prefix.'WALLET_RPC_URL');
        $daemon=self::endpoint($prefix.'DAEMON_RPC_URL');
        $user=getenv($prefix.'RPC_USER'); $password=getenv($prefix.'RPC_PASSWORD'); $primary=getenv($prefix.'WALLET_PRIMARY');
        if (!$user||!$password||!$primary||str_contains($user,':')||preg_match('/[\x00-\x1f\x7f]/',$user.$password)) {
            throw new RuntimeException('Private RPC credentials and pinned primary address required');
        }
        if ($wallet===$daemon) { throw new RuntimeException('Separate wallet and daemon RPC endpoints required'); }
        $other=$network==='mainnet'?'PAYWARR_MONEROPAY_STAGE_':'PAYWARR_MONEROPAY_LIVE_';
        foreach ([$wallet,$daemon] as $url) {
            foreach (['WALLET_RPC_URL','DAEMON_RPC_URL'] as $name) {
                $configured=getenv($other.$name);
                if (is_string($configured)&&rtrim($configured,'/')===$url) {
                    throw new RuntimeException('Separate mainnet and Stagenet RPC endpoints required');
                }
            }
        }
        $call=static function(string $url,string $method,array $params)use($user,$password):array {
            try {
                $id=bin2hex(random_bytes(12));
                $r=Http::withBasicAuth($user,$password)->asJson()->acceptJson()
                    ->connectTimeout(3)->timeout(10)->withOptions(['allow_redirects'=>false])
                    ->post($url.'/json_rpc',['jsonrpc'=>'2.0','id'=>$id,'method'=>$method,'params'=>(object)$params]);
                $body=$r->json();
                if (!$r->successful()||!is_array($body)||($body['id']??null)!==$id||
                    ($body['jsonrpc']??null)!=='2.0'||isset($body['error'])||!is_array($body['result']??null)) {
                    throw new RuntimeException('Invalid RPC reply');
                }
                return $body['result'];
            } catch (\Throwable) { throw new RuntimeException('Monero read-only RPC unavailable'); }
        };
        return new self($network,$primary,
            static fn(string $method,array $params):array=>$call($wallet,$method,$params),
            static fn():array=>$call($daemon,'get_info',[]),
            hash('sha256',$network."\0".$wallet."\0".$daemon."\0".$primary));
    }

    /** Return the last synchronized block index, rather than the next height. */
    public function height(): int
    {
        $d=($this->daemon)();
        $w=($this->wallet)('get_height',[]);
        $h=$d['height']??null; $target=$d['target_height']??null;
        if (($d['nettype']??null)!==$this->network||($d['synchronized']??null)!==true||
            ($d['offline']??null)!==false||($d['status']??null)!=='OK'||($d['untrusted']??null)!==false||
            !is_int($h)||$h<2||!is_int($target)||($target!==0&&$target>$h)||($w['height']??null)!==$h) {
            throw new RuntimeException('Wallet and daemon must be synchronized on the configured network');
        }
        return $h-1;
    }

    private function index(string $address,bool $unused=false): array
    {
        $v=($this->wallet)('validate_address',['address'=>$address,'any_net_type'=>false,'allow_openalias'=>false]);
        if (($v['valid']??null)!==true||($v['integrated']??null)!==false||
            ($v['subaddress']??null)!==true||($v['nettype']??null)!==$this->network) {
            throw new RuntimeException('Invalid receiving subaddress');
        }
        $i=($this->wallet)('get_address_index',['address'=>$address])['index']??null;
        if (!is_array($i)||($i['major']??null)!==0||!is_int($i['minor']??null)||$i['minor']<1) {
            throw new RuntimeException('Subaddress does not belong to receiving account');
        }
        $r=($this->wallet)('get_address',['account_index'=>0,'address_index'=>[$i['minor']]]);
        if (($r['address']??null)!==$this->primary||!is_array($r['addresses']??null)||
            count($r['addresses'])!==1||($r['addresses'][0]['address']??null)!==$address||
            ($r['addresses'][0]['address_index']??null)!==$i['minor']||
            ($unused&&($r['addresses'][0]['used']??null)!==false)) {
            throw new RuntimeException('Receiving wallet identity mismatch');
        }
        return ['account_index'=>0,'address_index'=>$i['minor']];
    }

    public function pin(string $address,int $createdHeight): array
    {
        if ($createdHeight<1||$this->height()<$createdHeight) { throw new RuntimeException('Invalid chain checkpoint'); }
        return ['address'=>$address,'created_height'=>$createdHeight]+$this->index($address,true);
    }

    public function verify(array $pin,array $receipt): bool
    {
        try {
            $height=$this->height();
            $i=$this->index($pin['address']);
            if ($i['account_index']!==($pin['account_index']??null)||$i['address_index']!==($pin['address_index']??null)) { return false; }
            $r=($this->wallet)('get_transfers',['in'=>true,'pool'=>true,'account_index'=>0,'subaddr_indices'=>[$i['address_index']]]);
            if (!empty($r['pool'])||!is_array($r['in']??null)) { return false; }
            return WalletReceiptPolicy::matches($pin,$receipt,['transfers'=>$r['in']],$height);
        } catch (\Throwable) { return false; }
    }
}
