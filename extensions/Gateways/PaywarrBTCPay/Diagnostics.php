<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Models\Gateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Historical diagnostics only. Never used to authorize checkout or settlement. */
final class Diagnostics
{
    private const TABLE='paywarr_btcpay_diagnostics';

    private static function fingerprint(Gateway $gateway,string $environment,string $kind): string
    {
        $settings=Runtime::settings($gateway);
        $fields=[$settings[$environment.'_url']??null,$settings[$environment.'_store']??null];
        if ($kind==='webhook') {
            $fields[]=Runtime::secret($environment,$gateway);
        } else {
            $key=$gateway->settings->firstWhere('key',$environment.'_api_key');
            $fields[]=[$key?->encrypted,$key?->value,Runtime::confirmationCounterEnabled($settings,$environment),
                (bool)($settings['lightning']??false)];
        }
        return hash_hmac('sha256',json_encode($fields,JSON_THROW_ON_ERROR),(string)config('app.key'));
    }

    private static function save(Gateway $gateway,string $environment,string $kind,array $result): void
    {
        DB::table(self::TABLE)->upsert([[
            'gateway_id'=>$gateway->id,'environment'=>$environment,'kind'=>$kind,
            'fingerprint'=>self::fingerprint($gateway,$environment,$kind),
            'result'=>json_encode($result,JSON_THROW_ON_ERROR),'checked_at'=>now()->utc()->toIso8601String(),
        ]],['gateway_id','environment','kind'],['fingerprint','result','checked_at']);
    }

    public static function last(Gateway $gateway,string $environment,string $kind): ?array
    {
        if (!Schema::hasTable(self::TABLE)) { return null; }
        $row=DB::table(self::TABLE)->where('gateway_id',$gateway->id)->where('environment',$environment)->where('kind',$kind)->first();
        if (!$row||!hash_equals($row->fingerprint,self::fingerprint($gateway,$environment,$kind))) { return null; }
        return ['checked_at'=>$row->checked_at,'result'=>json_decode($row->result,true,512,JSON_THROW_ON_ERROR)];
    }

    public static function check(Gateway $gateway,string $environment): array
    {
        $settings=Runtime::settings($gateway);
        $result=['connection'=>'not_checked','wallet'=>'not_checked','chain'=>'not_checked','sync'=>'not_checked','lightning'=>'not_checked'];
        $client=null;
        try {
            $client=Runtime::client($gateway,$environment);
            $result['connection']=$client->check()?'ok':'configuration_or_evidence';
        } catch (\Throwable $e) { $result['connection']=GreenfieldClient::diagnostic($e); }
        if ($client!==null&&$result['connection']==='ok') {
            try {
                $methods=$client->enabledMethods();
                $result['chain']=in_array('BTC-CHAIN',$methods,true)?'enabled':'missing';
                $result['lightning']=!empty($settings['lightning'])?(in_array('BTC-LN',$methods,true)?'enabled':'missing'):'not_requested';
            } catch (\Throwable $e) {
                $result['chain']=GreenfieldClient::diagnostic($e);
                $result['lightning']=empty($settings['lightning'])?'not_requested':$result['chain'];
            }
            try { $result['sync']=$client->synchronized()?'synced':'syncing'; }
            catch (\Throwable $e) { $result['sync']=GreenfieldClient::diagnostic($e); }
            if (!Runtime::confirmationCounterEnabled($settings,$environment)) { $result['wallet']='not_requested'; }
            else {
                try { $result['wallet']=$client->checkWallet()?'ok':'invalid_response'; }
                catch (\Throwable $e) { $result['wallet']=GreenfieldClient::diagnostic($e); }
            }
        }
        self::save($gateway,$environment,'connection',$result);
        return $result;
    }

    /** Only a signed, store-matched delivery for a known checkout counts. Never store its body or ID. */
    public static function webhook(Gateway $gateway,string $environment,string $providerId): void
    {
        try {
            $settings=Runtime::settings($gateway);
            if (!Schema::hasTable(self::TABLE)||!DB::table('paywarr_btcpay_attempts')
                ->where('gateway_id',$gateway->id)->where('environment',$environment)->where('provider_id',$providerId)
                ->where('store_id',$settings[$environment.'_store']??'')
                ->where('server_url',rtrim($settings[$environment.'_url']??'','/'))->exists()) { return; }
            self::save($gateway,$environment,'webhook',['delivery'=>'received']);
        } catch (\Throwable) { /* Observability must not block signed webhook reconciliation. */ }
    }
}
