<?php
declare(strict_types=1);

use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LiveRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePolicy;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

$liveGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'stage_test']);
Auth::login($nativeAdmin);
$stageNativeInvoice=new Invoice(['user_id'=>$nativeAdmin->id,'currency_code'=>'USD','status'=>'pending','due_at'=>now()->addDay()]);
$stageNativeInvoice->send_create_email=false;
$stageNativeInvoice->save();
$category=\App\Models\Category::create(['name'=>'Stage checkout fixture','slug'=>'stage-checkout-fixture']);
$product=\App\Models\Product::create(['name'=>'Stage subscription','slug'=>'stage-subscription','category_id'=>$category->id]);
$plan=$product->plans()->create(['name'=>'Monthly','type'=>'recurring','billing_period'=>1,'billing_unit'=>'month']);
$order=\App\Models\Order::create(['user_id'=>$nativeAdmin->id,'currency_code'=>'USD']);
$service=$order->services()->create(['user_id'=>$nativeAdmin->id,'product_id'=>$product->id,'plan_id'=>$plan->id,
    'price'=>4,'currency_code'=>'USD','quantity'=>1,'status'=>'pending']);
$stageNativeInvoice->items()->create(['reference_type'=>Service::class,'reference_id'=>$service->id,'price'=>4,'quantity'=>1,'description'=>'Stage subscription']);
$stageNativeAddress='7'.str_repeat('B',94);
$stageNativePrimary='5'.str_repeat('B',94);
$stageNativeHash=str_repeat('b',64);
$stageNativeOrder=''; $stageNativeAmount=0; $stageNativePaid=false; $stageNativeHeight=101; $stageNativeCreates=0;
$stageNativeClient=new MoneroPayClient('https://stage-native.example',static function($method,$path,$data)use(
    $stageNativeAddress,$stageNativeHash,&$stageNativeOrder,&$stageNativeAmount,&$stageNativePaid,&$stageNativeCreates
){
    if ($path==='/health') return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
    $at='2026-12-15T00:00:00Z';
    if ($method==='POST') {
        $stageNativeCreates++; $stageNativeOrder=$data['description']; $stageNativeAmount=$data['amount'];
        return ['address'=>$stageNativeAddress,'amount'=>$stageNativeAmount,'description'=>$stageNativeOrder,'created_at'=>$at];
    }
    return ['description'=>$stageNativeOrder,'created_at'=>$at,'complete'=>$stageNativePaid,
        'amount'=>['expected'=>$stageNativeAmount,'covered'=>['total'=>$stageNativePaid?$stageNativeAmount:0,'unlocked'=>$stageNativePaid?$stageNativeAmount:0]],
        'transactions'=>$stageNativePaid?[['amount'=>$stageNativeAmount,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>$stageNativeHash]]:[]];
},'stagenet');
$stageNativeWallet=new WalletRpc('stagenet',$stageNativePrimary,static function($method,$params)use(
    $stageNativeAddress,$stageNativePrimary,$stageNativeHash,&$stageNativeHeight,&$stageNativeAmount
){
    return match ($method) {
        'get_height'=>['height'=>$stageNativeHeight],
        'validate_address'=>['valid'=>true,'integrated'=>false,'subaddress'=>true,'nettype'=>'stagenet'],
        'get_address_index'=>['index'=>['major'=>0,'minor'=>1]],
        'get_address'=>['address'=>$stageNativePrimary,'addresses'=>[['address'=>$stageNativeAddress,'address_index'=>1,'used'=>false]]],
        'get_transfers'=>['in'=>[['address'=>$stageNativeAddress,'amount'=>$stageNativeAmount,'amounts'=>[$stageNativeAmount],
            'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'txid'=>$stageNativeHash,'type'=>'in','height'=>101,
            'unlock_time'=>0,'subaddr_index'=>['major'=>0,'minor'=>1]]]],
        default=>throw new RuntimeException('Unexpected stage native wallet method'),
    };
},static function()use(&$stageNativeHeight):array{
    return ['height'=>$stageNativeHeight,'target_height'=>$stageNativeHeight,'nettype'=>'stagenet','synchronized'=>true,
        'offline'=>false,'status'=>'OK','untrusted'=>false];
},str_repeat('b',64));
$stageInvoiceId=(int)$stageNativeInvoice->id;
$stageActor=(int)$nativeAdmin->id;
putenv('PAYWARR_MONEROPAY_STAGE_CHECKOUT_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::begin($stageInvoiceId,$stageActor,$stageNativeClient,$stageNativeWallet),'stage deployment switch ignored');
putenv('PAYWARR_MONEROPAY_STAGE_CHECKOUT_ENABLED=1');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=1');
rejectsCrypto(fn()=>LiveRuntime::begin($stageInvoiceId,$stageActor,$stageNativeClient,$stageNativeWallet),'conflicting network switches accepted');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::begin($stageInvoiceId,(int)$other->id,$stageNativeClient,$stageNativeWallet),'cross-account stage checkout accepted');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$liveInvoice->id,(int)$user->id,$stageNativeClient,$stageNativeWallet),'ordinary customer accepted in stage checkout');
rejectsCrypto(fn()=>LiveRuntime::begin($stageInvoiceId,$stageActor,$mainClient,$mainWallet),'mainnet accepted in stage checkout');
$stageInvoiceOrder=LiveRuntime::begin($stageInvoiceId,$stageActor,$stageNativeClient,$stageNativeWallet);
checkCrypto($stageNativeAmount===40000000000&&$stageNativeCreates===1,'incorrect fixed test rate');
checkCrypto(LiveRuntime::find($stageInvoiceId)['network']==='stagenet','native test attempt not marked');
checkCrypto(LiveRuntime::begin($stageInvoiceId,$stageActor,$stageNativeClient,$stageNativeWallet)===$stageInvoiceOrder&&$stageNativeCreates===1,'duplicate test request');
LiveRuntime::refresh($stageInvoiceId,$stageNativeClient,$stageNativeWallet);
checkCrypto($stageNativeInvoice->fresh()->status==='pending'&&$service->fresh()->status==='pending','unpaid stage invoice activated service');
$stageNativePaid=true; $stageNativeHeight=111;
putenv('PAYWARR_MONEROPAY_STAGE_CHECKOUT_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::refresh($stageInvoiceId,$stageNativeClient,$stageNativeWallet),'stage settlement switch ignored');
checkCrypto($stageNativeInvoice->fresh()->status==='pending','disabled stage checkout credited');
putenv('PAYWARR_MONEROPAY_STAGE_CHECKOUT_ENABLED=1');
LiveRuntime::refresh($stageInvoiceId,$stageNativeClient,$stageNativeWallet);
checkCrypto($stageNativeInvoice->fresh()->status==='paid'&&$service->fresh()->status==='active','verified stage product invoice did not activate service');
checkCrypto($stageNativeInvoice->transactions()->count()===1&&str_contains($stageNativeInvoice->transactions()->firstOrFail()->transaction_id,'stage'),'test credit missing network marker');
LiveRuntime::refresh($stageInvoiceId,$stageNativeClient,$stageNativeWallet);
checkCrypto($stageNativeInvoice->transactions()->count()===1,'duplicate test settlement');
checkCrypto(DB::table('paywarr_crypto_credit_claims')->where('reference',hash('sha256','stagenet:'.$stageNativeHash))->where('provider','monero-stage')->count()===1,'test credit claim not isolated');
putenv('PAYWARR_MONEROPAY_STAGE_CHECKOUT_ENABLED');
$liveGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'verified_auto']);
Auth::login($user);
echo "MONEROPAY-STAGE-CHECKOUT-INTEGRATION-OK\n";
