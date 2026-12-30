<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Request;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigStore;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPages;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

Auth::login($user);
rejectsCrypto(fn()=>(new ConfigPages())->index(Request::create('/moneropay/config')),'customer can view Monero configuration');
rejectsCrypto(fn()=>(new ConfigPages())->save(Request::create('/moneropay/config','POST',['URL'=>'https://wrong.example'])),'customer can change Monero configuration');
rejectsCrypto(fn()=>(new ConfigPages())->test(Request::create('/moneropay/config/test','POST')),'customer can test Monero connection');
putenv('PAYWARR_MONEROPAY_STAGE_URL=https://environment.example');
checkCrypto(ConfigStore::values('stagenet')['URL']==='https://environment.example','environment fallback unavailable');

$cfgPrimary='5'.str_repeat('A',94);
ConfigStore::save('stagenet',[
    'URL'=>'https://config-stage.example',
    'USER'=>'fixture-user',
    'PASSWORD'=>'fixture-provider-secret',
    'WALLET_RPC_URL'=>'https://config-wallet.example',
    'DAEMON_RPC_URL'=>'https://config-daemon.example',
    'RPC_USER'=>'fixture-rpc',
    'RPC_PASSWORD'=>'fixture-rpc-secret',
    'WALLET_PRIMARY'=>$cfgPrimary,
    'RATE_DEMO_KEY'=>'fixture-rate-secret',
],(int)$user->id);
$payload=DB::table('paywarr_monero_config')->where('network','stagenet')->value('payload');
foreach (['fixture-provider-secret','fixture-rpc-secret','fixture-rate-secret','config-stage.example'] as $secret) {
    checkCrypto(!str_contains($payload,$secret),'Monero settings stored in plaintext');
}
checkCrypto(ConfigStore::values('stagenet')['URL']==='https://config-stage.example','saved settings not preferred');
checkCrypto(ConfigStore::values('mainnet')['URL']==='','Stagenet settings leaked into mainnet');
ConfigStore::save('stagenet',['PASSWORD'=>'','RPC_PASSWORD'=>''],(int)$user->id);
checkCrypto(ConfigStore::values('stagenet')['PASSWORD']==='fixture-provider-secret'&&ConfigStore::values('stagenet')['RPC_PASSWORD']==='fixture-rpc-secret','blank replacement lost password');
rejectsCrypto(fn()=>ConfigStore::save('mainnet',['URL'=>'http://moneropay-stagenet:5000'],(int)$user->id),'mainnet plaintext accepted');
rejectsCrypto(fn()=>ConfigStore::save('stagenet',['URL'=>'http://moneropay.example:5000'],(int)$user->id),'plain HTTP outside Docker accepted');
checkCrypto(ConfigStore::values('stagenet')['URL']==='https://config-stage.example','failed validation modified saved settings');

Http::fake([
    'https://config-stage.example/health'=>static function($request) {
        checkCrypto($request->hasHeader('Authorization','Basic '.base64_encode('fixture-user:fixture-provider-secret')),'saved Monero credentials not used');
        return Http::response(['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]]);
    },
    'https://config-daemon.example/json_rpc'=>static function($request) {
        checkCrypto(!$request->hasHeader('Authorization'),'wallet credentials leaked to public daemon');
        checkCrypto($request['method']==='get_info','unexpected daemon diagnostic');
        return Http::response(['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>['height'=>501,'target_height'=>501,'nettype'=>'stagenet',
            'synchronized'=>true,'offline'=>false,'status'=>'OK','untrusted'=>false]]);
    },
    'https://config-wallet.example/json_rpc'=>static function($request)use($cfgPrimary) {
        checkCrypto($request->hasHeader('Authorization','Basic '.base64_encode('fixture-rpc:fixture-rpc-secret')),'saved RPC credentials not used');
        $result=match($request['method']){
            'get_height'=>['height'=>501],
            'get_address'=>['address'=>$cfgPrimary],
            default=>throw new RuntimeException('Unexpected wallet diagnostic method'),
        };
        return Http::response(['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>$result]);
    },
]);
checkCrypto(MoneroPayClient::configured()->healthy(),'saved API endpoint health failed');
checkCrypto(WalletRpc::configured()->status()===['network'=>'stagenet','height'=>500,'wallet_matches'=>true],'saved wallet diagnostic failed');
ConfigStore::save('stagenet',['URL'=>'http://moneropay-stagenet:5000'],(int)$user->id);
checkCrypto(MoneroPayClient::configured()->url==='http://moneropay-stagenet:5000','allowed Docker DNS failed');
putenv('PAYWARR_MONEROPAY_STAGE_URL');
// Plain HTTP to a public Stagenet daemon: never on mainnet, for the wallet or API, or with credentials.
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPolicy::daemonEndpoint('http://stage-daemon.example:38089','stagenet')==='http://stage-daemon.example:38089','explicit public stage daemon rejected');
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPolicy::daemonEndpoint('http://stage-daemon.example:38089','mainnet'),'mainnet accepted public plaintext daemon');
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPolicy::endpoint('http://stage-daemon.example:38089','stagenet'),'daemon exception leaked to wallet/API');
$cfgDaemon=ConfigStore::values('stagenet')['DAEMON_RPC_URL'];
ConfigStore::save('stagenet',['DAEMON_RPC_URL'=>'http://stage-daemon.example:38089','DAEMON_AUTH'=>'basic','DAEMON_USER'=>'fixture','DAEMON_PASSWORD'=>'fixture'],(int)$user->id);
try { WalletRpc::inspectDaemon('stagenet'); throw new LogicException('credentials sent in plain text'); }
catch (RuntimeException $e) { checkCrypto($e->getMessage()==='Public HTTP daemon must be unauthenticated','credentials sent to a public HTTP daemon'); }
ConfigStore::save('stagenet',['DAEMON_RPC_URL'=>$cfgDaemon,'DAEMON_AUTH'=>'none','DAEMON_USER'=>''],(int)$user->id,['DAEMON_PASSWORD']);
ConfigStore::save('stagenet',['WALLET_PRIMARY'=>''],(int)$user->id);
checkCrypto(WalletRpc::inspectWallet('stagenet')['address']===$cfgPrimary,'read-only address discovery failed');
checkCrypto(ConfigStore::values('stagenet')['WALLET_PRIMARY']==='','discovery silently pinned address');
ConfigStore::save('stagenet',['WALLET_PRIMARY'=>$cfgPrimary],(int)$user->id);
Http::swap(new \Illuminate\Http\Client\Factory());
ConfigStore::save('stagenet',['DAEMON_USER'=>'other-user','DAEMON_PASSWORD'=>'other-secret','DAEMON_AUTH'=>'basic'],(int)$user->id);
Http::fake(['https://config-daemon.example/json_rpc'=>static function($request) {
    checkCrypto($request->hasHeader('Authorization','Basic '.base64_encode('other-user:other-secret')),'separate daemon credentials missing');
    return Http::response(['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>['height'=>501,'target_height'=>501,'nettype'=>'stagenet',
        'synchronized'=>true,'offline'=>false,'status'=>'OK','untrusted'=>false]]);
}]);
checkCrypto(WalletRpc::inspectDaemon('stagenet')['height']===501,'authenticated daemon check failed');
ConfigStore::save('stagenet',['DAEMON_AUTH'=>'none','DAEMON_USER'=>''],(int)$user->id,['DAEMON_PASSWORD']);
checkCrypto(ConfigStore::values('stagenet')['DAEMON_PASSWORD']==='','explicit secret clearing failed');
echo "MONEROPAY-CONFIG-INTEGRATION-OK\n";
