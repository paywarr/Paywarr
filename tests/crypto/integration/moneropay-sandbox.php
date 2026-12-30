<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LiveRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

Auth::login($user);
$sandboxInvoice=$makeInvoice();
// Attach a genuine pending native service, with no external provider credentials.
$sbServer=\App\Models\Server::create(['name'=>'Sandbox fixture (no provider)','extension'=>'Paywarr','type'=>'server','enabled'=>false]);
$sbCategory=\App\Models\Category::create(['name'=>'Sandbox fixture','slug'=>'monero-sandbox-fixture']);
$sbProduct=\App\Models\Product::create(['name'=>'Sandbox monthly','slug'=>'monero-sandbox-monthly','category_id'=>$sbCategory->id,'server_id'=>$sbServer->id]);
$sbPlan=$sbProduct->plans()->create(['name'=>'Monthly','type'=>'recurring','billing_period'=>1,'billing_unit'=>'month']);
$sbService=\App\Models\Service::create(['user_id'=>$user->id,'product_id'=>$sbProduct->id,'plan_id'=>$sbPlan->id,'status'=>'pending','price'=>99,'quantity'=>1,'currency_code'=>'USD']);
$sandboxInvoice->items()->firstOrFail()->update(['reference_type'=>\App\Models\Service::class,'reference_id'=>$sbService->id]);
$sbOriginalQueue=\Illuminate\Support\Facades\Queue::getFacadeRoot();
\Illuminate\Support\Facades\Queue::fake([\App\Jobs\Server\CreateJob::class]);
$liveGateway->settings()->where('key','checkout_mode')->update(['value'=>'sandbox']);
$stagePrimary='5'.str_repeat('B',94);
$stageReceive='7'.str_repeat('B',94);
$stageHash=hash('sha256','moneropay-sandbox-test');
$sbHeight=101; $sbAmount=0; $sbOrder=''; $sbCreates=0; $sbPaid=false; $sbConfirmations=0; $sbWalletAmount=0; $sbUnavailable=false; $sbReads=0;
$sbTime='2026-12-15T00:00:00.196900067Z';
$sbStoredTime='2026-12-15T00:00:00.1969Z';
$sbTransport=static function($method,$path,$data)use(
    $stageReceive,$sbTime,$sbStoredTime,$stageHash,&$sbCreates,&$sbAmount,&$sbOrder,&$sbPaid,&$sbUnavailable,&$sbConfirmations,&$sbReads
){
    if ($path==='/health') return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
    if ($method==='POST'&&$path==='/receive') {
        $sbCreates++; $sbOrder=$data['description']; $sbAmount=$data['amount'];
        return ['address'=>$stageReceive,'amount'=>$sbAmount,'description'=>$sbOrder,'created_at'=>$sbTime];
    }
    checkCrypto($method==='GET'&&$path==='/receive/'.$stageReceive,'unexpected sandbox endpoint');
    $sbReads++;
    if ($sbUnavailable) { throw new RuntimeException('fixture provider unavailable'); }
    return ['description'=>$sbOrder,'created_at'=>$sbStoredTime,'complete'=>$sbPaid,
        'amount'=>['expected'=>$sbAmount,'covered'=>['total'=>($sbPaid||$sbConfirmations>0)?$sbAmount:0,'unlocked'=>$sbPaid?$sbAmount:0]],
        'transactions'=>($sbPaid||$sbConfirmations>0)?[['amount'=>$sbAmount,'confirmations'=>$sbPaid?10:$sbConfirmations,'locked'=>!$sbPaid,'double_spend_seen'=>false,'tx_hash'=>$stageHash]]:null];
};
$sbClient=new MoneroPayClient('https://sandbox.example',$sbTransport,'stagenet');
$sbWalletTransport=static function($method,$params)use($stageReceive,$stagePrimary,$stageHash,&$sbHeight,&$sbWalletAmount){
    return match ($method) {
        'get_height'=>['height'=>$sbHeight],
        'validate_address'=>['valid'=>true,'integrated'=>false,'subaddress'=>true,'nettype'=>'stagenet'],
        'get_address_index'=>['index'=>['major'=>0,'minor'=>1]],
        'get_address'=>['address'=>$stagePrimary,'addresses'=>[['address'=>$stageReceive,'address_index'=>1,'used'=>false]]],
        'get_transfers'=>['in'=>[['address'=>$stageReceive,'amount'=>$sbWalletAmount,'amounts'=>[$sbWalletAmount],'confirmations'=>10,
            'locked'=>false,'double_spend_seen'=>false,'txid'=>$stageHash,'type'=>'in','height'=>101,'unlock_time'=>0,
            'subaddr_index'=>['major'=>0,'minor'=>1]]]],
        default=>throw new RuntimeException('Unexpected sandbox wallet method'),
    };
};
$sbDaemonTransport=static function()use(&$sbHeight):array{
    return ['height'=>$sbHeight,'target_height'=>$sbHeight,'nettype'=>'stagenet','synchronized'=>true,
        'offline'=>false,'status'=>'OK','untrusted'=>false];
};
$sbWallet=new WalletRpc('stagenet',$stagePrimary,$sbWalletTransport,$sbDaemonTransport,str_repeat('b',64));

$liveMode('disabled');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$sbClient,$sbWallet),'disabled sandbox started');
$liveMode('sandbox');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$other->id,$sbClient,$sbWallet),'cross-account sandbox accepted');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$mainClient,$mainWallet),'mainnet client accepted in sandbox');
// Use Paymenter's real gateway discovery and native pay dispatcher. Only the external HTTP services are faked.
$sbEnv=[
    'URL'=>'https://sandbox.example','USER'=>'fixture','PASSWORD'=>'fixture',
    'WALLET_RPC_URL'=>'https://sandbox-wallet.example','RPC_USER'=>'fixture','RPC_PASSWORD'=>'fixture',
    'WALLET_AUTH'=>'basic','WALLET_PRIMARY'=>$stagePrimary,'DAEMON_RPC_URL'=>'https://sandbox-daemon.example','DAEMON_AUTH'=>'none',
];
foreach ($sbEnv as $key=>$value) { putenv('PAYWARR_MONEROPAY_STAGE_'.$key.'='.$value); }
\Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake([
    'https://sandbox.example/*'=>static fn($r)=>\Illuminate\Support\Facades\Http::response($sbTransport($r->method(),parse_url($r->url(),PHP_URL_PATH),$r->data())),
    'https://sandbox-wallet.example/json_rpc'=>static fn($r)=>\Illuminate\Support\Facades\Http::response(['jsonrpc'=>'2.0','id'=>$r['id'],'result'=>$sbWalletTransport($r['method'],$r['params']??[])]),
    'https://sandbox-daemon.example/json_rpc'=>static fn($r)=>\Illuminate\Support\Facades\Http::response(['jsonrpc'=>'2.0','id'=>$r['id'],'result'=>$sbDaemonTransport()]),
]);
// Test coins are free, so a customer is neither offered them nor able to ask for them.
checkCrypto(!in_array($liveGateway->id,array_column(\App\Helpers\ExtensionHelper::getCheckoutGateways(99,'USD','invoice',$sandboxInvoice->items),'id')),'sandbox offered to a customer');
rejectsCrypto(fn()=>\App\Helpers\ExtensionHelper::pay($liveGateway->fresh(),$sandboxInvoice->fresh()),'customer started a sandbox payment');
checkCrypto($sbCreates===0&&LiveRuntime::find((int)$sandboxInvoice->id)===null,'refused sandbox payment reached the provider');
$sbRole=$user->role_id; $user->forceFill(['role_id'=>$nativeAdminRole->id])->save(); $user->refresh(); Auth::login($user);
$available=\App\Helpers\ExtensionHelper::getCheckoutGateways(99,'USD','invoice',$sandboxInvoice->items);
checkCrypto(in_array($liveGateway->id,array_column($available,'id')),'sandbox missing from native payment options');
$sbRedirect=\App\Helpers\ExtensionHelper::pay($liveGateway->fresh(),$sandboxInvoice->fresh());
checkCrypto($sbRedirect===route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$sandboxInvoice->id]),'sandbox did not redirect from native invoice checkout');
$sbId=LiveRuntime::find((int)$sandboxInvoice->id)['order_id'];
$sbClient=MoneroPayClient::configured('stagenet');
$sbWallet=WalletRpc::configured('stagenet');
checkCrypto($sbAmount===99000000000&&$sbCreates===1,'wrong fixed sandbox quote');
checkCrypto(LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$sbClient,$sbWallet)===$sbId&&$sbCreates===1,'duplicate sandbox provider request');
checkCrypto(LiveRuntime::find((int)$sandboxInvoice->id)['network']==='stagenet','sandbox network not pinned');
$sbPages=new \Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePages();
$sbStatus=static fn()=>$sbPages->status((int)$sandboxInvoice->id)->getData(true);
$sbReady=$sbStatus();
checkCrypto($sbReady['phase']==='awaiting'&&$sbReady['payment_available']===true,'pending sandbox status not payable');
checkCrypto($sbReady['payment']['amount']==='0.099'&&$sbReady['payment']['address']===$stageReceive,'incorrect pinned payment details');
$liveMode('disabled');
$sbDisabled=$sbStatus();
checkCrypto($sbDisabled['phase']==='unavailable'&&$sbDisabled['payment']===null&&!$sbDisabled['payment_available'],'disabled sandbox still requested funds');
$liveMode('sandbox');
checkCrypto($sbStatus()['payment']===$sbReady['payment']&&$sbCreates===1,'re-enabled sandbox replaced the pinned payment');
$sbUnavailable=true;
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
$sbPaused=$sbStatus();
checkCrypto($sbPaused['phase']==='unavailable'&&$sbPaused['payment_available']===false&&$sbPaused['payment']===null,'unavailable verification exposed payment details');
$sbUnavailable=false;
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
$sbRestored=$sbStatus();
checkCrypto($sbRestored['phase']==='awaiting'&&$sbRestored['payment']===$sbReady['payment']&&$sbCreates===1,'recovered checkout changed or lost payment instructions');

$sbConfirmations=8;
$sbBefore=$sbReads;
Auth::login($other);
rejectsCrypto(fn()=>$sbPages->refresh((int)$sandboxInvoice->id),'foreign customer refresh accepted');
Auth::login($user);
checkCrypto($sbReads===$sbBefore,'unauthorized refresh touched provider');
$sbManual=$sbPages->refresh((int)$sandboxInvoice->id)->getData(true);
checkCrypto($sbManual['check_requested']===true&&$sbReads===$sbBefore+1,'manual refresh did not perform real provider check');
$sbManualAgain=$sbPages->refresh((int)$sandboxInvoice->id)->getData(true);
checkCrypto($sbManualAgain['check_requested']===false&&$sbReads===$sbBefore+1,'manual refresh bypassed shared cooldown');
LiveRuntime::sweep();
checkCrypto($sbReads===$sbBefore+1,'scheduler bypassed manual cooldown');

$sbProgress=$sbStatus();
checkCrypto($sbProgress['phase']==='confirming'&&$sbProgress['confirmations']===8&&$sbProgress['detected_before_deadline']===true,'timely confirmation progress not exposed');
checkCrypto($sbProgress['payment']===null&&!$sbProgress['payment_available'],'detected payment still offers sending instructions');
$sbUnavailable=true;
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
$sbStale=$sbStatus();
checkCrypto($sbStale['confirmations']===null&&$sbStale['detected_before_deadline']===true,'unavailable observation shown as current or deadline restored');
$sbUnavailable=false;
$sbPaid=true; $sbHeight=111; $sbWalletAmount=$sbAmount-1;
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
checkCrypto($sandboxInvoice->fresh()->status==='pending'&&$sbService->fresh()->status==='pending','unverified sandbox credited or activated service');
$sbVerifying=$sbStatus();
checkCrypto($sbVerifying['phase']==='verifying'&&$sbVerifying['confirmations']===10&&$sbVerifying['payment']===null&&!$sbVerifying['payment_available'],'verification still invited customer to send funds');
$sbWalletAmount=$sbAmount;
$liveMode('verified_auto');
rejectsCrypto(fn()=>LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet),'test payment recorded after switching to mainnet');
$liveMode('sandbox');
// Simulate elapsed cooldown without changing real system time.
DB::table('paywarr_monero_live_attempts')->where('invoice_id',$sandboxInvoice->id)
    ->update(['next_check_at'=>now()->timestamp-1]);
LiveRuntime::sweep();
checkCrypto($sandboxInvoice->fresh()->status==='paid'&&$sandboxInvoice->transactions()->count()===1,'verified sandbox did not credit native invoice');
$sbRecorded=$sbStatus();
checkCrypto($sbRecorded['phase']==='credited'&&$sbRecorded['confirmations']===10&&$sbRecorded['payment']===null&&!$sbRecorded['payment_available'],'credited checkout still invited customer to send funds');
$readEvidence=require '/crypto-invoice-evidence.php';
$xmEvidence=$readEvidence((int)$sandboxInvoice->id);
checkCrypto($xmEvidence['invoice_status']==='paid'&&$xmEvidence['native_transactions']===1&&($xmEvidence['service_status_counts']['active']??0)===1&&$xmEvidence['attempts']['XMR'][0]['matching_native_transactions']===1&&$xmEvidence['attempts']['XMR'][0]['credit_claims']===1&&$xmEvidence['attempts']['XMR'][0]['sandbox_credit_claims']===1&&$xmEvidence['attempts']['XMR'][0]['live_credit_claims']===0&&$xmEvidence['attempts']['XMR'][0]['local_attempt_id']>0&&$xmEvidence['attempts']['XMR'][0]['recorded_confirmations']===10,'local paid XMR evidence incorrect');
checkCrypto(!str_contains(json_encode($xmEvidence),$sbId)&&!str_contains(json_encode($xmEvidence),$stageHash)&&!str_contains(json_encode($xmEvidence),$stageReceive),'evidence leaked provider identifiers');
checkCrypto($sbService->fresh()->status==='active'&&$sbService->fresh()->expires_at!==null,'native paid event did not activate service');
checkCrypto(\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\Server\CreateJob::class,fn($job)=>(int)$job->service->id===(int)$sbService->id)->count()===1,'native provisioning job not dispatched');
checkCrypto(str_contains($sandboxInvoice->transactions()->firstOrFail()->transaction_id,'pw-xmr-stage-'),'sandbox credit not identifiable');
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
checkCrypto($sandboxInvoice->transactions()->count()===1,'sandbox double credit');
checkCrypto(\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\Server\CreateJob::class,fn($job)=>(int)$job->service->id===(int)$sbService->id)->count()===1,'sandbox provisioning duplicated');
// A failed receive POST is ambiguous: no new address may be requested on retry.
foreach (['transport','unauthorized','redirect','invalid_response'] as $failure) {
    $failureInvoice=$makeInvoice(); $failedCreates=0;
    \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake([
        'https://sandbox.example/*'=>static function($r)use($failure,&$failedCreates,$sbTransport) {
            if ($r->method()==='POST') {
                $failedCreates++;
                if ($failure==='transport') throw new \Illuminate\Http\Client\ConnectionException('private-provider-fixture');
                if ($failure==='invalid_response') return \Illuminate\Support\Facades\Http::response('private-provider-fixture',200);
                return \Illuminate\Support\Facades\Http::response('private-provider-fixture',$failure==='redirect'?302:401,['Location'=>'https://private-provider-fixture.invalid']);
            }
            return \Illuminate\Support\Facades\Http::response($sbTransport($r->method(),parse_url($r->url(),PHP_URL_PATH),$r->data()));
        },
        'https://sandbox-wallet.example/json_rpc'=>static fn($r)=>\Illuminate\Support\Facades\Http::response(['jsonrpc'=>'2.0','id'=>$r['id'],'result'=>$sbWalletTransport($r['method'],$r['params']??[])]),
        'https://sandbox-daemon.example/json_rpc'=>static fn($r)=>\Illuminate\Support\Facades\Http::response(['jsonrpc'=>'2.0','id'=>$r['id'],'result'=>$sbDaemonTransport()]),
    ]);
    try {
        \App\Helpers\ExtensionHelper::pay($liveGateway->fresh(),$failureInvoice->fresh());
        throw new LogicException('failed Monero provider returned checkout');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $message=$e->errors()['selectedMethod'][0]??'';
        checkCrypto(str_contains($message,'Contact support')&&!str_contains($message,'private-provider-fixture'),'unsafe or missing Monero customer feedback');
    }
    $failed=LiveRuntime::find((int)$failureInvoice->id);
    checkCrypto($failed['state']==='review'&&$failed['reason']==='creation_uncertain'&&empty($failed['address']),'ambiguous Monero creation not held for review');
    $retry=\App\Helpers\ExtensionHelper::pay($liveGateway->fresh(),$failureInvoice->fresh());
    checkCrypto($retry===route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$failureInvoice->id])&&$failedCreates===1&&
        LiveRuntime::find((int)$failureInvoice->id)['order_id']===$failed['order_id'],'ambiguous Monero retry allocated another destination');
    checkCrypto($failureInvoice->fresh()->status==='pending'&&$failureInvoice->transactions()->count()===0,'failed Monero checkout credited invoice');
}
\Illuminate\Support\Facades\Queue::swap($sbOriginalQueue);
foreach (array_keys($sbEnv) as $key) { putenv('PAYWARR_MONEROPAY_STAGE_'.$key); }
$user->forceFill(['role_id'=>$sbRole])->save(); $user->refresh();
\Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
$liveGateway->settings()->where('key','checkout_mode')->update(['value'=>'verified_auto']);
echo "MONEROPAY-SANDBOX-INTEGRATION-OK\n";
