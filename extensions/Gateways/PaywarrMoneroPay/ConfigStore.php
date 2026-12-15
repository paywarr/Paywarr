<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ConfigStore
{
    private const TABLE='paywarr_monero_config';

    public static function saved(string $network): array
    {
        ConfigPolicy::prefix($network);
        if (!Schema::hasTable(self::TABLE)) { return []; }
        $payload=DB::table(self::TABLE)->where('network',$network)->value('payload');
        if ($payload===null) { return []; }
        $values=json_decode(Crypt::decryptString($payload),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($values)) { throw new RuntimeException('Invalid encrypted configuration'); }
        return $values;
    }

    public static function values(string $network): array
    {
        $prefix=ConfigPolicy::prefix($network);
        $env=[];
        foreach (ConfigPolicy::FIELDS as $key) {
            $env[$key]=(string)getenv($prefix.$key);
        }
        $env['RATE_DEMO_KEY']=(string)getenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY');
        return array_replace($env,self::saved($network));
    }

    public static function save(string $network,array $input,int $actor,array $clear=[]): void
    {
        ConfigPolicy::prefix($network);
        if ($actor<1) { throw new RuntimeException('Administrator required'); }
        DB::transaction(static function()use($network,$input,$actor,$clear){
            // Preserve a previously saved secret when its replacement is left blank.
            $values=ConfigPolicy::merge(self::saved($network),$input,$clear);
            $effective=array_replace(self::values($network),$values);
            foreach (['URL','WALLET_RPC_URL','DAEMON_RPC_URL'] as $key) {
                if ($effective[$key]!=='') {
                    $key==='DAEMON_RPC_URL'?ConfigPolicy::daemonEndpoint($effective[$key],$network):ConfigPolicy::endpoint($effective[$key],$network,ConfigPolicy::httpHosts());
                }
            }
            if ($effective['WALLET_PRIMARY']!==''&&!preg_match('/\A'.($network==='stagenet'?'5':'4').'[1-9A-HJ-NP-Za-km-z]{94}\z/',$effective['WALLET_PRIMARY'])) {
                throw new RuntimeException('Invalid primary wallet for selected network');
            }
            ConfigPolicy::authMode($network,'wallet',$effective);
            ConfigPolicy::authMode($network,'daemon',$effective);
            foreach (['USER','PASSWORD','RPC_USER','RPC_PASSWORD','DAEMON_USER','DAEMON_PASSWORD','RATE_DEMO_KEY'] as $key) {
                if (strlen($effective[$key])>512||preg_match('/[\x00-\x1f\x7f]/',$effective[$key])) {
                    throw new RuntimeException('Invalid credentials');
                }
            }
            DB::table(self::TABLE)->upsert([[
                'network'=>$network,'payload'=>Crypt::encryptString(json_encode($values,JSON_THROW_ON_ERROR)),
                'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
            ]],['network'],['payload','updated_by','updated_at']);
        });
    }

    public static function rateKey(): string
    {
        return self::values('stagenet')['RATE_DEMO_KEY'];
    }
}
