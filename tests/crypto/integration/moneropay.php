<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\StageRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaywarrMoneroPay;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\StagePages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

$before=[];
foreach (['invoices','invoice_transactions','services','paywarr_crypto_credit_claims'] as $table) {
    $before[$table]=DB::table($table)->orderBy($table==='paywarr_crypto_credit_claims'?'reference':'id')->get()->toJson();
}
$stageAddress='77Vx9cs1VPicFndSVgYUvTdLCJEZw9h81hXLMYsjBCXSJfUehLa9TDW3Ffh45SQa7xb6dUs18mpNxfUhQGqfwXPSMrvKhVp';
$stageOrder=null; $stageAmount=0; $stageCreates=0; $stagePaid=false;
$stageTime='2026-12-15T00:00:00Z';
$stageClient=new MoneroPayClient('https://stage.example',static function($method,$path,$data)use(&$stageOrder,&$stageAmount,&$stageCreates,&$stagePaid,$stageTime,$stageAddress){
    if ($path==='/health') {
        return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
    }
    if ($method==='POST' && $path==='/receive') {
        $stageCreates++; $stageOrder=$data['description']; $stageAmount=$data['amount'];
        checkCrypto(count($data)===2,'customer metadata passed to MoneroPay');
        return ['address'=>$stageAddress,'amount'=>$stageAmount,'description'=>$stageOrder,'created_at'=>$stageTime];
    }
    checkCrypto($method==='GET' && $path==='/receive/'.$stageAddress,'unexpected MoneroPay endpoint');
    return ['description'=>$stageOrder,'created_at'=>$stageTime,'complete'=>$stagePaid,
        'amount'=>['expected'=>$stageAmount,'covered'=>['total'=>$stagePaid?$stageAmount:0,'unlocked'=>$stagePaid?$stageAmount:0]],
        'transactions'=>$stagePaid?[['amount'=>$stageAmount,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>str_repeat('c',64)]]:[]];
});
$stagePlugin=new PaywarrMoneroPay(['checkout_mode'=>'disabled']);
$stagePlugin->boot();
app('router')->getRoutes()->refreshNameLookups();
app('router')->getRoutes()->refreshActionLookups();
checkCrypto(app('router')->has('extensions.paywarr-moneropay.stage'),'Stagenet page not registered');
checkCrypto(app('router')->has('extensions.paywarr-moneropay.status'),'Stagenet status route not registered');
checkCrypto(!$stagePlugin->canUseGateway(99,'USD','invoice'),'live Monero offered');
rejectsCrypto(fn()=>$stagePlugin->pay($invoice,99),'live Monero payment enabled');
Auth::login($user);
rejectsCrypto(fn()=>(new StagePages())->index(Request::create('/moneropay/stagenet')),'customer accessed test administration');
rejectsCrypto(fn()=>(new StagePages())->status('pw-xmr-stage-'.str_repeat('a',32)),'customer accessed Stagenet status');
$order=StageRuntime::begin((int)$user->id,'0.001',$stageClient);
checkCrypto($stageCreates===1&&$order===$stageOrder,'test attempt not created');
$row=StageRuntime::find((int)$user->id,$order);
checkCrypto($row['state']==='pending'&&$row['address']===$stageAddress&&(int)$row['atomic_amount']===1000000000,'test receipt not bound');
checkCrypto(StageRuntime::find((int)$other->id,$order)===null,'other actor can read attempt');
rejectsCrypto(fn()=>StageRuntime::refresh((int)$other->id,$order,$stageClient),'other actor can refresh attempt');
$wrongClient=new MoneroPayClient('https://changed.example',static fn()=>throw new RuntimeException('Unexpected call'));
rejectsCrypto(fn()=>StageRuntime::refresh((int)$user->id,$order,$wrongClient),'changed endpoint accepted');
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='pending','empty receipt incorrectly settled');
$qr=\Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaymentUri::qr($stageAddress,1000000000);
checkCrypto(is_string($qr)&&str_starts_with($qr,'data:image/svg+xml;base64,')&&str_contains(base64_decode(substr($qr,26)),'<svg'),'local QR generation failed');
$stagePaid=true;
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='test_paid','exact test receipt not detected');
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='test_paid','replay changed test receipt');
$stagePaid=false;
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='review','regression not flagged');
foreach ($before as $table=>$snapshot) {
    checkCrypto(DB::table($table)->orderBy($table==='paywarr_crypto_credit_claims'?'reference':'id')->get()->toJson()===$snapshot,'Stagenet changed '.$table);
}
echo "MONEROPAY-STAGENET-INTEGRATION-OK\n";
