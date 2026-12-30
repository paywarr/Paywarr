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

    public static function endpoint(string $url,string $network): string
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
        if ($scheme==='http'&&$network==='stagenet'&&self::internal($url)) { return rtrim($url,'/'); }
        throw new RuntimeException('HTTPS required, except for a Stagenet container by its name');
    }

    /** A container's name on the Docker network. It has no dot, so it is never an address on the internet. */
    public static function internal(string $url): bool
    {
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));
        return $host!=='localhost'&&preg_match('/\A[a-z][a-z0-9-]{0,62}\z/',$host)===1;
    }

    /** A public Stagenet daemon may be plain HTTP. WalletRpc never sends it credentials. */
    public static function daemonEndpoint(string $url,string $network): string
    {
        try { return self::endpoint($url,$network); }
        catch (RuntimeException $e) {
            // An address on the own network is the administrator's to choose; this machine and cloud metadata are not.
            $host=strtolower((string)parse_url($url,PHP_URL_HOST));
            $number=preg_match('/(\A|\.)[0-9][^.]*\.?\z/',$host)===1;
            if (preg_match('/(\A|\.)localhost\.?\z/',$host)||
                ($number&&!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_RES_RANGE))) { throw $e; }
            if ($network==='stagenet'&&strlen($url)<=512&&filter_var($url,FILTER_VALIDATE_URL)&&
                preg_match('~\Ahttp://[a-zA-Z0-9.-]+:[0-9]{1,5}/?\z~',$url)) { return rtrim($url,'/'); }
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
