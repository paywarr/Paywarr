<?php
declare(strict_types=1);

use App\Models\Gateway;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Diagnostics;

// Runs after the native lifecycle tests, which delivered real signed route requests against a simulated server.
$diagnosticGateway=Gateway::query()->where('extension','PaywarrBTCPay')->firstOrFail();
$diagTable='paywarr_btcpay_diagnostics';
checkCrypto(Diagnostics::last($diagnosticGateway,'test','webhook')['result']['delivery']==='received','signed checkout webhook not recorded');
$known=DB::table('paywarr_btcpay_attempts')->where('environment','test')->where('state','credited')->value('provider_id');
checkCrypto(is_string($known),'no completed test invoice for webhook check');
DB::table($diagTable)->where('environment','test')->where('kind','webhook')->delete();
checkCrypto($hook($known,'test','wrong')===403&&$hook($known,'test',null,'wrong-store')===204&&
    $hook('unknown-invoice','test')===204&&Diagnostics::last($diagnosticGateway,'test','webhook')===null,'unverified webhook recorded');
checkCrypto($hook($known,'test')===204&&Diagnostics::last($diagnosticGateway,'test','webhook')!==null,'signed known webhook not recorded');
$set('test_webhook_secret','rotated-private-secret',true);
checkCrypto(Diagnostics::last($diagnosticGateway->fresh(),'test','webhook')===null,'old webhook proof survived secret change');
$set('test_webhook_secret','test-secret',true);

// Isolated fake, with a precise GET-only allowlist and no extra permissions.
Http::swap(new Factory());
$set('test_confirmations',true);
$set('lightning',true);
$diagCalls=0; $diagResponse='ok';
Http::fake(static function(Request $request) use(&$diagCalls,&$diagResponse) {
    $diagCalls++;
    checkCrypto($request->method()==='GET'&&$request->hasHeader('Authorization','token test-key'),'readiness used wrong method or credential');
    $path=parse_url($request->url(),PHP_URL_PATH);
    if ($diagResponse==='redirect') { return Http::response('private-response',302,['Location'=>'https://private-proxy.example']); }
    if ($path==='/api/v1/server/info') {
        return Http::response(['fullySynched'=>$diagResponse==='ok','onion'=>'private-onion']);
    }
    if ($path==='/api/v1/stores/test-store') { return Http::response(['id'=>'test-store']); }
    if ($path==='/api/v1/stores/test-store/invoices') { return Http::response([]); }
    if ($path==='/api/v1/stores/test-store/payment-methods') {
        checkCrypto(str_contains($request->url(),'includeConfig=false'),'readiness requested payment method secrets');
        return Http::response($diagResponse==='ok'?
            [['paymentMethodId'=>'BTC-CHAIN','enabled'=>true],['paymentMethodId'=>'BTC-LN','enabled'=>true]]:
            [['paymentMethodId'=>'BTC-CHAIN','enabled'=>false]]);
    }
    if ($path==='/api/v1/stores/test-store/payment-methods/BTC-CHAIN/wallet/transactions') {
        return $diagResponse==='ok'?Http::response([]):Http::response('private-wallet-response',403);
    }
    throw new \RuntimeException('Unexpected readiness endpoint');
});
$diagnosticGateway=$diagnosticGateway->fresh();
$result=Diagnostics::check($diagnosticGateway,'test');
checkCrypto($result===['connection'=>'ok','wallet'=>'ok','chain'=>'enabled','sync'=>'synced','lightning'=>'enabled'],'healthy readiness results incorrect');
$before=$diagCalls; $saved=Diagnostics::last($diagnosticGateway->fresh(),'test','connection');
checkCrypto($saved['result']===$result&&is_string($saved['checked_at'])&&$before===$diagCalls,'persisted readiness lost or caused HTTP');
checkCrypto(Diagnostics::last($diagnosticGateway,'live','connection')===null,'test readiness leaked to mainnet');
$diagResponse='degraded';
$result=Diagnostics::check($diagnosticGateway,'test');
checkCrypto($result===['connection'=>'ok','wallet'=>'forbidden','chain'=>'missing','sync'=>'syncing','lightning'=>'missing'],'degraded readiness misreported');
$diagResponse='redirect';
$result=Diagnostics::check($diagnosticGateway,'test');
checkCrypto($result['connection']==='redirect'&&$result['wallet']==='not_checked'&&$result['sync']==='not_checked','redirect was treated as readiness');
$stored=json_encode(DB::table($diagTable)->get());
foreach (['test-key','test-secret','private-response','private-proxy','private-wallet','private-onion'] as $s) {
    checkCrypto(!str_contains($stored,$s),'diagnostics persisted private provider data');
}
$set('test_store','changed-store');
checkCrypto(Diagnostics::last($diagnosticGateway->fresh(),'test','connection')===null&&
    Diagnostics::last($diagnosticGateway->fresh(),'test','webhook')===null,'stale readiness survived store change');
$set('test_store','test-store');
$set('lightning',false);
echo "BTCPAY-READINESS-INTEGRATION-OK\n";
