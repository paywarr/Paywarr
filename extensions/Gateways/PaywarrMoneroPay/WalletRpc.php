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

    /** Separate authentication per endpoint. Legacy RPC_USER/PASSWORD are wallet-only. */
    private static function connection(string $network,string $kind): array
    {
        $v=ConfigStore::values($network);
        $wallet=$kind==='wallet';
        $url=$wallet?ConfigPolicy::endpoint($v['WALLET_RPC_URL'],$network,ConfigPolicy::httpHosts()):
            ConfigPolicy::daemonEndpoint($v['DAEMON_RPC_URL'],$network);
        $mode=ConfigPolicy::authMode($network,$kind,$v);
        $user=$v[$wallet?'RPC_USER':'DAEMON_USER'];
        $password=$v[$wallet?'RPC_PASSWORD':'DAEMON_PASSWORD'];
        if ($mode==='none') {
            if ($network==='mainnet'||($wallet&&!str_starts_with($url,'http://'))) {
                throw new RuntimeException('Authenticated private RPC required');
            }
            // Never forward credentials when no authentication is selected.
            $user=$password='';
        } elseif ($user===''||$password===''||str_contains($user,':')||preg_match('/[\x00-\x1f\x7f]/',$user.$password)) {
            throw new RuntimeException('RPC credentials missing or invalid');
        }
        // Public plaintext daemon requests must never carry credentials.
        if (!$wallet&&str_starts_with($url,'http://')&&$mode!=='none'&&
            !in_array(parse_url($url,PHP_URL_HOST),ConfigPolicy::httpHosts(),true)) {
            throw new RuntimeException('Public HTTP daemon must be unauthenticated');
        }
        $other=ConfigStore::values($network==='mainnet'?'stagenet':'mainnet');
        foreach (['WALLET_RPC_URL','DAEMON_RPC_URL'] as $name) {
            if (rtrim($other[$name],'/')===$url) { throw new RuntimeException('Separate mainnet and Stagenet RPC endpoints required'); }
        }
        if (rtrim($v[$wallet?'DAEMON_RPC_URL':'WALLET_RPC_URL'],'/')===$url) {
            throw new RuntimeException('Separate wallet and daemon RPC endpoints required');
        }
        $call=static function(string $method,array $params)use($url,$mode,$user,$password):array {
            $id=bin2hex(random_bytes(12));
            $request=Http::asJson()->acceptJson()->connectTimeout(3)->timeout(10)->withOptions(['allow_redirects'=>false]);
            if ($mode==='basic') { $request=$request->withBasicAuth($user,$password); }
            if ($mode==='digest') { $request=$request->withDigestAuth($user,$password); }
            try { $r=$request->post($url.'/json_rpc',['jsonrpc'=>'2.0','id'=>$id,'method'=>$method,'params'=>(object)$params]); }
            catch (\Throwable) { throw new RuntimeException('RPC connection failed (DNS, port, TLS or timeout)'); }
            if (in_array($r->status(),[401,403],true)) { throw new RuntimeException('RPC authentication rejected'); }
            $body=$r->json();
            if (!$r->successful()||!is_array($body)||($body['id']??null)!==$id||
                ($body['jsonrpc']??null)!=='2.0'||isset($body['error'])||!is_array($body['result']??null)) {
                throw new RuntimeException('Invalid RPC response');
            }
            return $body['result'];
        };
        return [$url,$call];
    }

    public static function configured(string $network='stagenet'): self
    {
        [$wallet,$walletCall]=self::connection($network,'wallet');
        [$daemon,$daemonCall]=self::connection($network,'daemon');
        $primary=ConfigStore::values($network)['WALLET_PRIMARY'];
        return new self($network,$primary,$walletCall,
            static fn():array=>$daemonCall('get_info',[]),
            hash('sha256',$network."\0".$wallet."\0".$daemon."\0".$primary));
    }

    /** Discovery is read-only and never replaces an existing pinned address. */
    public static function inspectWallet(string $network): array
    {
        [, $call]=self::connection($network,'wallet');
        $result=$call('get_address',['account_index'=>0,'address_index'=>[0]]);
        $address=$result['address']??null;
        $prefix=$network==='stagenet'?'5':'4';
        if (!is_string($address)||!preg_match('/\A'.$prefix.'[1-9A-HJ-NP-Za-km-z]{94}\z/',$address)) {
            throw new RuntimeException('Wallet address does not match configured network');
        }
        $height=$call('get_height',[])['height']??null;
        if (!is_int($height)||$height<1) { throw new RuntimeException('Invalid wallet height'); }
        $pin=ConfigStore::values($network)['WALLET_PRIMARY'];
        return ['address'=>$address,'height'=>$height,'matches'=>$pin!==''&&hash_equals($pin,$address)];
    }

    public static function inspectDaemon(string $network): array
    {
        [, $call]=self::connection($network,'daemon');
        $d=$call('get_info',[]);
        return ['height'=>self::daemonHeight($d,$network)];
    }

    private static function daemonHeight(array $d,string $network): int
    {
        $h=$d['height']??null; $target=$d['target_height']??null;
        if (($d['nettype']??null)!==$network||($d['synchronized']??null)!==true||
            ($d['offline']??null)!==false||($d['status']??null)!=='OK'||($d['untrusted']??null)!==false||
            !is_int($h)||$h<2||!is_int($target)||($target!==0&&$target>$h)) {
            throw new RuntimeException('Daemon must be synchronized on configured network');
        }
        return $h;
    }

    /** Return the last synchronized block index, rather than the next height. */
    public function height(): int
    {
        $d=($this->daemon)();
        $w=($this->wallet)('get_height',[]);
        $h=self::daemonHeight($d,$this->network);
        if (($w['height']??null)!==$h) {
            throw new RuntimeException('Wallet and daemon must be synchronized on the configured network');
        }
        return $h-1;
    }

    public function status(): array
    {
        $height=$this->height();
        $r=($this->wallet)('get_address',['account_index'=>0,'address_index'=>[0]]);
        if (($r['address']??null)!==$this->primary) { throw new RuntimeException('Receiving wallet identity mismatch'); }
        return ['network'=>$this->network,'height'=>$height,'wallet_matches'=>true];
    }

    /** Read-only reporting from the pinned wallet, never from a browser-supplied endpoint. */
    public function overview(): array
    {
        $status=$this->status();
        $balance=($this->wallet)('get_balance',['all_accounts'=>true]);
        $transfers=($this->wallet)('get_transfers',['in'=>true,'pool'=>true,'all_accounts'=>true,
            'filter_by_height'=>true,'min_height'=>max(0,$status['height']-WalletOverview::HISTORY_BLOCKS)]);
        $r=($this->wallet)('get_address',['account_index'=>0,'address_index'=>[0]]);
        if (($r['address']??null)!==$this->primary) { throw new RuntimeException('Receiving wallet identity mismatch'); }
        return WalletOverview::snapshot($this->network,$status['height'],$balance,$transfers);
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
