<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use RuntimeException;

final class ConfigPolicy
{
    public const FIELDS=['URL','USER','PASSWORD','WALLET_RPC_URL','DAEMON_RPC_URL','RPC_USER','RPC_PASSWORD','WALLET_AUTH','DAEMON_USER','DAEMON_PASSWORD','DAEMON_AUTH','WALLET_PRIMARY'];
    public const SECRETS=['PASSWORD','RPC_PASSWORD','DAEMON_PASSWORD','RATE_DEMO_KEY'];

    public static function prefix(string $network): string
    {
        return match($network){'stagenet'=>'PAYWARR_MONEROPAY_STAGE_','mainnet'=>'PAYWARR_MONEROPAY_LIVE_',default=>throw new RuntimeException('Invalid network')};
    }

    public static function endpoint(string $url,string $network,array $hosts=[]): string
    {
        self::prefix($network);
        if (strlen($url)>512||!filter_var($url,FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\x7f\\\\]/',$url)) {
            throw new RuntimeException('Invalid endpoint');
        }
        $parts=parse_url($url);
        $host=strtolower($parts['host']??'');
        if ($host===''||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])) {
            throw new RuntimeException('Invalid endpoint');
        }
        $scheme=$parts['scheme']??'';
        if ($scheme==='https') { return rtrim($url,'/'); }
        // Plain HTTP is opt-in at deployment level, for exact internal Docker DNS names only.
        if ($scheme==='http'&&$network==='stagenet'&&preg_match('/\A[a-z][a-z0-9-]{0,62}\z/',$host)&&
            $host!=='localhost'&&in_array($host,$hosts,true)) { return rtrim($url,'/'); }
        throw new RuntimeException('HTTPS required unless an internal Stagenet hostname is explicitly allowed');
    }

    public static function httpHosts(): array
    {
        return array_values(array_filter(array_map('trim',explode(',',strtolower((string)getenv('PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS'))))));
    }

    /** Public plaintext daemon is an explicit, credential-free Stagenet exception only. */
    public static function daemonEndpoint(string $url,string $network): string
    {
        try { return self::endpoint($url,$network,self::httpHosts()); }
        catch (RuntimeException $e) {
            $allowed=array_map('trim',explode(',',(string)getenv('PAYWARR_MONEROPAY_STAGE_PUBLIC_DAEMONS')));
            if ($network==='stagenet'&&strlen($url)<=512&&filter_var($url,FILTER_VALIDATE_URL)&&
                preg_match('~\Ahttp://[a-zA-Z0-9.-]+:[0-9]{1,5}/?\z~',$url)&&
                in_array(rtrim($url,'/'),$allowed,true)) { return rtrim($url,'/'); }
            throw $e;
        }
    }

    public static function authMode(string $network,string $kind,array $values): string
    {
        $mode=$values[$kind==='wallet'?'WALLET_AUTH':'DAEMON_AUTH']??'';
        if ($mode==='') { return $kind==='daemon'&&$network==='stagenet'?'none':'basic'; }
        if (!in_array($mode,['none','basic','digest'],true)||($network==='mainnet'&&$mode==='none')) { throw new RuntimeException('Invalid RPC authentication mode'); }
        return $mode;
    }

    public static function merge(array $old,array $new,array $clear=[]): array
    {
        foreach ($new as $key=>$value) {
            if (!is_string($value)||!in_array($key,[...self::FIELDS,'RATE_DEMO_KEY'],true)) {
                throw new RuntimeException('Invalid configuration field');
            }
            if (in_array($key,self::SECRETS,true)&&$value==='') { continue; }
            $old[$key]=$value;
        }
        foreach ($clear as $key) {
            if (!in_array($key,self::SECRETS,true)) { throw new RuntimeException('Invalid secret reset'); }
            $old[$key]='';
        }
        return $old;
    }
}
