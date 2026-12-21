<?php
declare(strict_types=1);

use App\Models\Gateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LiveRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePages;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

$nativeAdminRole=\App\Models\Role::create(['name'=>'Monero native gateway admin','permissions'=>['*']]);
$nativeAdmin=\App\Models\User::create(['first_name'=>'Gateway','last_name'=>'Admin','email'=>'monero-native-admin@example.com','password'=>bcrypt('fixture-password'),'role_id'=>$nativeAdminRole->id]);
Auth::login($user);
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrMoneroPay\GatewayForm::persist(null,['name'=>'Monero fixture','extension'=>'PaywarrMoneroPay','settings'=>['checkout_mode'=>'verified_auto']]),'customer can create native Monero gateway');
Auth::login($nativeAdmin);
$liveGateway=\Paymenter\Extensions\Gateways\PaywarrMoneroPay\GatewayForm::persist(null,['name'=>'Monero fixture','extension'=>'PaywarrMoneroPay','settings'=>['checkout_mode'=>'verified_auto']]);
checkCrypto($liveGateway->settings()->where('key','checkout_mode')->value('value')==='verified_auto','native gateway creation did not save mode');
Auth::login($user);
$liveInvoice=$makeInvoice();
$mainAddress='8'.str_repeat('A',94);
$mainPrimary='4'.str_repeat('A',94);
$mainHash=str_repeat('9',64);
$mainHeight=101; $mainAmount=0; $mainOrder=''; $mainCreates=0; $mainPaid=false; $walletAmount=0;
$mainTime='2026-12-15T00:00:00Z';
$mainClient=new MoneroPayClient('https://mainnet.example',static function($method,$path,$data)use(
    $mainAddress,$mainTime,$mainHash,&$mainCreates,&$mainAmount,&$mainOrder,&$mainPaid
){
    if ($path==='/health') return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
    if ($method==='POST'&&$path==='/receive') {
        $mainCreates++; $mainOrder=$data['description']; $mainAmount=$data['amount'];
        checkCrypto(count($data)===2,'live order leaked customer information');
        return ['address'=>$mainAddress,'amount'=>$mainAmount,'description'=>$mainOrder,'created_at'=>$mainTime];
    }
    checkCrypto($method==='GET'&&$path==='/receive/'.$mainAddress,'unexpected MoneroPay mainnet endpoint');
    return ['description'=>$mainOrder,'created_at'=>$mainTime,'complete'=>$mainPaid,
        'amount'=>['expected'=>$mainAmount,'covered'=>['total'=>$mainPaid?$mainAmount:0,'unlocked'=>$mainPaid?$mainAmount:0]],
        'transactions'=>$mainPaid?[['amount'=>$mainAmount,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>$mainHash]]:[]];
},'mainnet');
$mainWallet=new WalletRpc('mainnet',$mainPrimary,static function($method,$params)use($mainAddress,$mainPrimary,$mainHash,&$mainHeight,&$walletAmount){
    return match ($method) {
        'get_height'=>['height'=>$mainHeight],
        'validate_address'=>['valid'=>true,'integrated'=>false,'subaddress'=>true,'nettype'=>'mainnet'],
        'get_address_index'=>['index'=>['major'=>0,'minor'=>1]],
        'get_address'=>['address'=>$mainPrimary,'addresses'=>[['address'=>$mainAddress,'address_index'=>1,'used'=>false]]],
        'get_transfers'=>['in'=>[['address'=>$mainAddress,'amount'=>$walletAmount,'amounts'=>[$walletAmount],'confirmations'=>10,
            'locked'=>false,'double_spend_seen'=>false,'txid'=>$mainHash,'type'=>'in','height'=>101,'unlock_time'=>0,
            'subaddr_index'=>['major'=>0,'minor'=>1]]]],
        default=>throw new RuntimeException('Unexpected wallet method'),
    };
},static function()use(&$mainHeight):array{
    return ['height'=>$mainHeight,'target_height'=>$mainHeight,'nettype'=>'mainnet','synchronized'=>true,
        'offline'=>false,'status'=>'OK','untrusted'=>false];
},str_repeat('f',64));
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$liveInvoice->id,(int)$user->id,$mainClient,$mainWallet),'live deployment gate ignored');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=1');
putenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY=fixture-key');
Cache::forget('paywarr:moneropay:market-rates:v1');
Http::fake(['https://api.coingecko.com/api/v3/simple/price*'=>static fn()=>Http::response([
    'monero'=>['dkk'=>2500.25,'eur'=>335,'usd'=>375,'last_updated_at'=>now()->timestamp],
])]);
rejectsCrypto(fn()=>LiveRuntime::begin((int)$liveInvoice->id,(int)$other->id,$mainClient,$mainWallet),'cross-account mainnet creation accepted');
rejectsCrypto(fn()=>LiveRuntime::begin((int)$liveInvoice->id,(int)$user->id,$stageClient,$mainWallet),'stage client accepted in mainnet');
$liveOrder=LiveRuntime::begin((int)$liveInvoice->id,(int)$user->id,$mainClient,$mainWallet);
checkCrypto($mainAmount===264000000000&&$mainCreates===1,'wrong live quote');
checkCrypto(LiveRuntime::begin((int)$liveInvoice->id,(int)$user->id,$mainClient,$mainWallet)===$liveOrder&&$mainCreates===1,'duplicate provider request');
$liveRow=LiveRuntime::find((int)$liveInvoice->id);
checkCrypto($liveRow['state']==='pending'&&$liveRow['address']===$mainAddress&&(int)$liveRow['created_height']===100,'live wallet pin not stored');
Auth::login($other);
rejectsCrypto(fn()=>(new LivePages())->status((int)$liveInvoice->id),'cross-account live status accepted');
Auth::login($user);
$mainPaid=true; $mainHeight=111; $walletAmount=$mainAmount-1;
LiveRuntime::refresh((int)$liveInvoice->id,$mainClient,$mainWallet);
checkCrypto($liveInvoice->fresh()->status==='pending'&&$liveInvoice->transactions()->count()===0&&
    LiveRuntime::find((int)$liveInvoice->id)['state']==='wallet_pending','provider-only or wrong wallet evidence credited');
$walletAmount=$mainAmount;
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
rejectsCrypto(fn()=>LiveRuntime::refresh((int)$liveInvoice->id,$mainClient,$mainWallet),'live kill switch ignored');
checkCrypto($liveInvoice->fresh()->status==='pending','disabled live credited');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=1');
LiveRuntime::refresh((int)$liveInvoice->id,$mainClient,$mainWallet);
checkCrypto($liveInvoice->fresh()->status==='paid'&&$liveInvoice->transactions()->count()===1&&
    LiveRuntime::find((int)$liveInvoice->id)['state']==='credited','native XMR credit failed');
checkCrypto((int)$liveInvoice->transactions()->firstOrFail()->gateway_id===(int)$liveGateway->id,'wrong Monero gateway credited');
LiveRuntime::refresh((int)$liveInvoice->id,$mainClient,$mainWallet);
checkCrypto($liveInvoice->transactions()->count()===1,'duplicate XMR credit');
checkCrypto(DB::table('paywarr_crypto_credit_claims')->where('reference',hash('sha256',$mainHash))->count()===1,'missing shared credit claim');
$legacyBefore=DB::table('paywarr_crypto_attempts')->count()+DB::table('paywarr_btcpay_attempts')->count();
$legacyReport=\Paymenter\Extensions\Gateways\PaywarrMoneroPay\LegacyAudit::report();
checkCrypto(count($legacyReport)===2&&!$legacyReport[0]['empty']&&!$legacyReport[1]['empty'],'retirement audit missed historical records');
foreach ($legacyReport as $report) {
    $ids=Gateway::query()->where('extension',$report['gateway'])->pluck('id');
    checkCrypto($ids->count()>0&&$report['configured']===$ids->count(),'retirement audit missed configured gateways');
    checkCrypto($report['invoice_transactions']>0&&$report['invoice_transactions']===DB::table('invoice_transactions')->whereIn('gateway_id',$ids)->count(),'retirement audit missed native invoice transactions');
}
checkCrypto($legacyBefore===DB::table('paywarr_crypto_attempts')->count()+DB::table('paywarr_btcpay_attempts')->count(),'retirement audit mutated history');
$walletPages=new \Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletPages();
rejectsCrypto(fn()=>$walletPages->history('mainnet',[]),'customer could read Monero admin history');
Auth::login($nativeAdmin);
$history=$walletPages->history('mainnet',['reference'=>(string)$liveInvoice->id,'state'=>'credited']);
checkCrypto($history->perPage()===50&&$history->total()===1&&(int)$history->items()[0]->invoice_id===(int)$liveInvoice->id,'Monero invoice history search failed');
checkCrypto($walletPages->history('stagenet',['reference'=>$liveOrder])->total()===0,'Monero history leaked across networks');
checkCrypto($walletPages->history('mainnet',['reference'=>$liveOrder,'state'=>'pending'])->total()===0,'Monero history ignored state filter');
checkCrypto(!isset($history->items()[0]->endpoint)&&!isset($history->items()[0]->wallet_identity),'Monero history exposed connection details');
$links=\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages::invoiceLinks([$liveInvoice->id]);
checkCrypto(isset($links[$liveInvoice->id]),'native invoice link unavailable to staff');
$nativeInvoiceResource=\App\Admin\Resources\InvoiceResource::class;
$nativeInvoicePage=isset($nativeInvoiceResource::getPages()['view'])?'view':'edit';
checkCrypto($links[$liveInvoice->id]===$nativeInvoiceResource::getUrl($nativeInvoicePage,['record'=>$liveInvoice],panel:'admin'),'wrong native invoice route for this Paymenter version');
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages::invoiceLinks([0])===[],'missing invoice got an admin link');
$reviewRole=\App\Models\Role::create(['name'=>'Crypto history without invoice view','permissions'=>['admin.invoices.viewAny','admin.invoice_transactions.viewAny','admin.gateways.update']]);
$reviewStaff=\App\Models\User::create(['first_name'=>'Review','last_name'=>'Staff','email'=>'monero-review-staff@example.com','password'=>bcrypt('fixture-password'),'role_id'=>$reviewRole->id]);
Auth::login($reviewStaff);
checkCrypto($walletPages->history('mainnet',['reference'=>$liveOrder])->total()===1,'review staff cannot read permitted history');
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages::invoiceLinks([$liveInvoice->id])===[],'review staff without view permission got an admin link');
$reviewRole->update(['permissions'=>['admin.invoices.viewAny','admin.invoices.view','admin.invoice_transactions.viewAny','admin.gateways.update']]);
Auth::login($reviewStaff->fresh());
$readOnlyLinks=\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages::invoiceLinks([$liveInvoice->id]);
checkCrypto(isset($readOnlyLinks[$liveInvoice->id])===($nativeInvoicePage==='view'),'read-only staff link did not respect native page availability');
Auth::login($user);
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages::invoiceLinks([$liveInvoice->id])===[],'customer got native admin invoice link');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');
putenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY');
echo "MONEROPAY-NATIVE-CREDIT-INTEGRATION-OK\n";
