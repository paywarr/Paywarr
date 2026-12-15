<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LiveRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePolicy;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

Auth::login($user);
$sandboxInvoice=$makeInvoice();
$liveGateway->settings()->where('key','checkout_mode')->update(['value'=>'sandbox']);
$stagePrimary='5'.str_repeat('B',94);
$stageReceive='7'.str_repeat('B',94);
$stageHash=str_repeat('b',64);
$sbHeight=101; $sbAmount=0; $sbOrder=''; $sbCreates=0; $sbPaid=false; $sbWalletAmount=0;
$sbTime='2026-12-15T00:00:00Z';
$sbClient=new MoneroPayClient('https://sandbox.example',static function($method,$path,$data)use(
    $stageReceive,$sbTime,$stageHash,&$sbCreates,&$sbAmount,&$sbOrder,&$sbPaid
){
    if ($path==='/health') return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
    if ($method==='POST'&&$path==='/receive') {
        $sbCreates++; $sbOrder=$data['description']; $sbAmount=$data['amount'];
        return ['address'=>$stageReceive,'amount'=>$sbAmount,'description'=>$sbOrder,'created_at'=>$sbTime];
    }
    checkCrypto($method==='GET'&&$path==='/receive/'.$stageReceive,'unexpected sandbox endpoint');
    return ['description'=>$sbOrder,'created_at'=>$sbTime,'complete'=>$sbPaid,
        'amount'=>['expected'=>$sbAmount,'covered'=>['total'=>$sbPaid?$sbAmount:0,'unlocked'=>$sbPaid?$sbAmount:0]],
        'transactions'=>$sbPaid?[['amount'=>$sbAmount,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>$stageHash]]:[]];
},'stagenet');
$sbWallet=new WalletRpc('stagenet',$stagePrimary,static function($method,$params)use($stageReceive,$stagePrimary,$stageHash,&$sbHeight,&$sbWalletAmount){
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
},static function()use(&$sbHeight):array{
    return ['height'=>$sbHeight,'target_height'=>$sbHeight,'nettype'=>'stagenet','synchronized'=>true,
        'offline'=>false,'status'=>'OK','untrusted'=>false];
},str_repeat('b',64));

putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
putenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$sbClient,$sbWallet),'sandbox deployment gate ignored');
putenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED=1');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$other->id,$sbClient,$sbWallet),'cross-account sandbox accepted');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$mainClient,$mainWallet),'mainnet client accepted in sandbox');
$sbId=LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$sbClient,$sbWallet);
checkCrypto($sbAmount===99000000000&&$sbCreates===1,'wrong fixed sandbox quote');
checkCrypto(LiveRuntime::begin((int)$sandboxInvoice->id,(int)$user->id,$sbClient,$sbWallet)===$sbId&&$sbCreates===1,'duplicate sandbox provider request');
checkCrypto(LiveRuntime::find((int)$sandboxInvoice->id)['network']==='stagenet','sandbox network not pinned');
$sbPaid=true; $sbHeight=111; $sbWalletAmount=$sbAmount-1;
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
checkCrypto($sandboxInvoice->fresh()->status==='pending','unverified sandbox credited');
$sbWalletAmount=$sbAmount;
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=1');
rejectsCrypto(fn()=>LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet),'simultaneous live and sandbox activation allowed');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
checkCrypto($sandboxInvoice->fresh()->status==='paid'&&$sandboxInvoice->transactions()->count()===1,'verified sandbox did not credit native invoice');
checkCrypto(str_contains($sandboxInvoice->transactions()->firstOrFail()->transaction_id,'pw-xmr-stage-'),'sandbox credit not identifiable');
LiveRuntime::refresh((int)$sandboxInvoice->id,$sbClient,$sbWallet);
checkCrypto($sandboxInvoice->transactions()->count()===1,'sandbox double credit');
putenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED=0');
$liveGateway->settings()->where('key','checkout_mode')->update(['value'=>'verified_auto']);
echo "MONEROPAY-SANDBOX-INTEGRATION-OK\n";
