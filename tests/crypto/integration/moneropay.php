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
checkCrypto(app('router')->has('extensions.paywarr-moneropay.wallet'),'wallet overview route missing');
checkCrypto(app('router')->has('extensions.paywarr-moneropay.wallet-status'),'wallet status route missing');
checkCrypto(app('router')->has('extensions.paywarr-moneropay.stage'),'Stagenet page not registered');
checkCrypto(app('router')->has('extensions.paywarr-moneropay.status'),'Stagenet status route not registered');
checkCrypto(!$stagePlugin->canUseGateway(99,'USD','invoice'),'live Monero offered');
rejectsCrypto(fn()=>$stagePlugin->pay($invoice,99),'live Monero payment enabled');
Auth::login($user);
$walletPages=new \Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletPages();
rejectsCrypto(fn()=>$walletPages->index('stagenet'),'customer accessed wallet page');
rejectsCrypto(fn()=>$walletPages->status('mainnet'),'customer accessed wallet data');
$staffMenu=\Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaywarrMoneroPay::staffNavigation();
checkCrypto($staffMenu['condition']===false,'ordinary customer can see Monero administration');
checkCrypto($staffMenu['paywarr_section']==='admin','Monero tools not grouped under administration');
checkCrypto(count($staffMenu['children'])===3,'wallet networks or diagnostics missing');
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
$seen=StageRuntime::find((int)$user->id,$order);
checkCrypto($seen['observed_tx_hash']===str_repeat('c',64)&&$seen['first_seen_at']!==null,'timely transaction not pinned');
// Advance the test clock logically by moving only the deadline after the observed receipt.
DB::table('paywarr_monero_stage_attempts')->where('order_id',$order)->update([
    'first_seen_at'=>now()->timestamp-120,'expires_at'=>now()->subMinute(),
]);
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='test_paid','timely pinned payment lost after expiration');
$stagePaid=false;
checkCrypto(StageRuntime::refresh((int)$user->id,$order,$stageClient)['state']==='review','regression not flagged');
foreach ($before as $table=>$snapshot) {
    checkCrypto(DB::table($table)->orderBy($table==='paywarr_crypto_credit_claims'?'reference':'id')->get()->toJson()===$snapshot,'Stagenet changed '.$table);
}
// Fiat quote: a different test address and a fake public rate feed; no live invoice.
putenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY=fixture-key');
\Illuminate\Support\Facades\Cache::forget('paywarr:moneropay:market-rates:v1');
\Illuminate\Support\Facades\Http::fake(['https://api.coingecko.com/api/v3/simple/price*'=>static function($request){
    checkCrypto($request->hasHeader('x-cg-demo-api-key','fixture-key'),'missing rate key');
    parse_str(parse_url($request->url(),PHP_URL_QUERY),$query);
    checkCrypto($query['ids']==='monero'&&$query['vs_currencies']==='dkk,eur,usd'&&count($query)===4,'unexpected rate request data');
    return \Illuminate\Support\Facades\Http::response(['monero'=>['dkk'=>2500.25,'eur'=>335,'usd'=>375,'last_updated_at'=>now()->timestamp]]);
}]);
$fiatAddress='7'.str_repeat('A',94);
$fiatClient=new MoneroPayClient('https://stage.example',static function($method,$path,$data)use($fiatAddress,$stageTime){
    if ($path==='/health') { return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]]; }
    checkCrypto($path==='/receive'&&$method==='POST'&&$data['amount']===39996000400,'wrong locked XMR quote');
    return ['address'=>$fiatAddress,'amount'=>$data['amount'],'description'=>$data['description'],'created_at'=>$stageTime];
});
$fiatOrder=StageRuntime::beginFiat((int)$user->id,'DKK','100.00',$fiatClient);
$fiatRow=StageRuntime::find((int)$user->id,$fiatOrder);
checkCrypto($fiatRow['fiat_currency']==='DKK'&&$fiatRow['fiat_price']==='100.00'&&$fiatRow['fiat_rate']==='2500.25'&&
    (int)$fiatRow['atomic_amount']===39996000400,'fiat snapshot not stored');
foreach ($before as $table=>$snapshot) {
    checkCrypto(DB::table($table)->orderBy($table==='paywarr_crypto_credit_claims'?'reference':'id')->get()->toJson()===$snapshot,'Fiat Stagenet changed '.$table);
}
// More than one history page, with a different actor's matching state.
$historyTable=DB::table('paywarr_monero_stage_attempts');
$extra=[];
for ($i=0;$i<52;$i++) {
    $extra[]=['actor_id'=>$user->id,'order_id'=>'pw-xmr-stage-'.bin2hex(random_bytes(16)),
        'endpoint'=>'https://stage.example','atomic_amount'=>1000000000,'state'=>'review',
        'expires_at'=>now(),'created_at'=>now(),'updated_at'=>now()];
}
$foreign=['actor_id'=>$other->id,'order_id'=>'pw-xmr-stage-'.bin2hex(random_bytes(16))]+$extra[0];
$historyTable->insert([...$extra,$foreign]);
$firstPage=StageRuntime::historyPage((int)$user->id,['state'=>'review']);
$secondPage=StageRuntime::historyPage((int)$user->id,['state'=>'review'],2);
checkCrypto($firstPage->total()===53&&count($firstPage->items())===50&&count($secondPage->items())===3,
    'filtered diagnostic history failed to paginate');
checkCrypto($secondPage->items()[2]->order_id===$order,'old diagnostic attempt is not reachable');
checkCrypto(!property_exists($firstPage->items()[0],'endpoint')&&!property_exists($firstPage->items()[0],'address'),
    'diagnostic history exposes wallet metadata');
checkCrypto(StageRuntime::historyPage((int)$user->id,['reference'=>$order])->total()===1,
    'exact diagnostic order search failed');
checkCrypto(StageRuntime::historyPage((int)$user->id,['reference'=>$foreign['order_id']])->total()===0,
    'another actor diagnostic reference leaked');
checkCrypto(StageRuntime::historyPage((int)$other->id,['state'=>'review'])->total()===1,
    'diagnostic history not actor scoped');
$historyHtml=view('paywarr-moneropay::stage',[
    'history'=>$firstPage->appends(['state'=>'review']),'filters'=>['state'=>'review'],
    'states'=>StagePages::historyStates(),'selected'=>null,'configured'=>false,'paymentAvailable'=>false,
    'qr'=>null,'ratesConfigured'=>false,'errors'=>new \Illuminate\Support\ViewErrorBag,
])->render();
checkCrypto(str_contains($historyHtml,'name="reference"')&&str_contains($historyHtml,'name="state"')
    &&str_contains($historyHtml,'state=review')&&!str_contains($historyHtml,$foreign['order_id']),
    'diagnostic filter UI or paginated links missing, or foreign reference exposed');
$historyTable->whereIn('order_id',array_column([...$extra,$foreign],'order_id'))->delete();
putenv('PAYWARR_MONEROPAY_RATE_DEMO_KEY');
echo "MONEROPAY-STAGENET-INTEGRATION-OK\n";
