<?php
declare(strict_types=1);

// Automatic Bitcoin payments through the real routes, models and database. BTCPay Server itself is simulated.
use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use App\Models\Invoice;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as Incoming;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\InvoicePolicy;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\PaywarrBTCPay;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime;

$bp=Gateway::query()->where('extension','PaywarrBTCPay')->firstOrFail();
$set=static function(string $key,mixed $value,bool $secret=false) use($bp) { $bp->settings()->updateOrCreate(['key'=>$key],['value'=>$value,'encrypted'=>$secret]); };
foreach (['live','test'] as $e) {
    $set($e.'_url',"https://bp-$e.example"); $set($e.'_store',$e.'-store');
    $set($e.'_api_key',$e.'-key',true); $set($e.'_webhook_secret',$e.'-secret',true);
}
$set('live_confirmations',false); // Explicit opt-out is still honored.
$btcForm=\Paymenter\Extensions\Gateways\PaywarrBTCPay\GatewayForm::components(ExtensionHelper::settingsToArray($bp->fresh()->settings));
checkCrypto(count($btcForm)===3,'Bitcoin form must have checkout and two network sections');
checkCrypto(array_map(static fn($section)=>$section->getHeading(),$btcForm)===[__('Checkout mode'),__('Mainnet — real BTC'),__('Testnet — test BTC')],'Bitcoin form network headings incorrect');
foreach ($btcForm as $section) { checkCrypto(!$section->isCollapsible(),'Bitcoin configuration must remain expanded'); }

$mode=static fn(string $value)=>$set('checkout_mode',$value);
$plugin=static fn()=>new PaywarrBTCPay(ExtensionHelper::settingsToArray($bp->fresh()->settings));

$address=static function(string $hrp,int $n): string {
    $abc='qpzry9x8gf2tvdw0s3jn54khce6mua7l'; $data=[0];
    for ($i=0;$i<32;$i++) { $data[]=$i<6?($n>>($i*5))&31:3; }
    $poly=static function(array $values): int { $chk=1; foreach ($values as $v) { $top=$chk>>25; $chk=(($chk&0x1ffffff)<<5)^$v;
        foreach ([0x3b6a57b2,0x26508e6d,0x1ea119fa,0x3d4233dd,0x2a1462b3] as $i=>$g) { if (($top>>$i)&1) { $chk^=$g; } } } return $chk; };
    $wide=array_merge(array_map(fn($c)=>ord($c)>>5,str_split($hrp)),[0],array_map(fn($c)=>ord($c)&31,str_split($hrp)));
    $sum=$poly([...$wide,...$data,0,0,0,0,0,0])^1;
    for ($i=0;$i<6;$i++) { $data[]=($sum>>(5*(5-$i)))&31; }
    return $hrp.'1'.implode('',array_map(fn($d)=>$abc[$d],$data));
};
$server=[]; $n=0; $down=false; $createFailure=null; $wallet=[]; $walletCalls=0; $walletDenied=false;
$fake=static function(Request $request) use(&$server,&$n,&$down,$address,&$wallet,&$walletCalls,&$walletDenied,&$createFailure) {
    if ($down) { return Http::response('',502); }
    $env=str_contains($request->url(),'bp-test')?'test':'live';
    checkCrypto($request->hasHeader('Authorization',"token $env-key"),'key of the other network used');
    if (str_contains($request->url(),'/wallet/transactions?')) {
        return $walletDenied?Http::response('',403):Http::response([]);
    }
    if (str_contains($request->url(),'/wallet/transactions/')) {
        $walletCalls++;
        checkCrypto(str_contains($request->url(),"/stores/$env-store/payment-methods/BTC-CHAIN/"),'wrong wallet scope');
        if ($walletDenied) { return Http::response('',403); }
        return Http::response($wallet[basename($request->url())]??[],isset($wallet[basename($request->url())])?200:404);
    }
    if ($request->method()==='POST') {
        if ($createFailure!==null) {
            if ($createFailure==='transport') throw new \Illuminate\Http\Client\ConnectionException('private-provider-fixture');
            if ($createFailure==='invalid_response') return Http::response('private-provider-fixture',200);
            return Http::response('private-provider-fixture',$createFailure==='redirect'?302:401,['Location'=>'https://private-provider-fixture.invalid']);
        }
        checkCrypto(DB::connection()->transactionLevel()===0,'BTC provider called in reservation transaction');
        $n++; $id="$env$n"; $data=$request->data(); $to=$address($env==='test'?'tb':'bc',$n);
        $methods=[['paymentMethodId'=>'BTC-CHAIN','currency'=>'BTC','destination'=>$to,'amount'=>'0.001','due'=>'0.001','totalPaid'=>'0','payments'=>[]]];
        if (in_array('BTC-LN',$data['checkout']['paymentMethods'],true)) {
            $methods[]=array_replace($methods[0],['paymentMethodId'=>'BTC-LN','destination'=>'lnbc1m1'.str_repeat('q',80)]);
        }
        $server[$id]=['invoice'=>['id'=>$id,'storeId'=>"$env-store",'amount'=>$data['amount'],'paidAmount'=>'0','currency'=>$data['currency'],
            'status'=>'New','additionalStatus'=>'None','metadata'=>$data['metadata'],'expirationTime'=>now()->addMinutes(15)->timestamp,
            'checkout'=>$data['checkout'],'checkoutLink'=>"https://bp-$env.example/i/$id"],'methods'=>$methods];
        return Http::response($server[$id]['invoice']);
    }
    return str_ends_with($request->url(),'/payment-methods')?Http::response($server[basename(dirname($request->url()))]['methods']):
        Http::response($server[basename($request->url())]['invoice']);
};
Http::fake(['https://bp-live.example/*'=>$fake,'https://bp-test.example/*'=>$fake]);
$pays=static function(string $id,array $values,string $status='Settled',string $extra='None') use(&$server) {
    $sum=array_sum($values); $m=&$server[$id]['methods'][0]; $m['payments']=[];
    foreach ($values as $tx=>$value) { $m['payments'][]=['id'=>hash('sha256',$tx).'-0','value'=>number_format($value,8,'.',''),'status'=>$status==='Processing'?'Processing':'Settled','destination'=>$m['destination']]; }
    $m['due']=number_format(0.001-$sum,8,'.','');
    $server[$id]['invoice']=array_replace($server[$id]['invoice'],['status'=>$status,'additionalStatus'=>$extra,'paidAmount'=>number_format(99*$sum/0.001,2,'.','')]);
};
$http=static function(string $method,string $uri,?string $body=null,array $headers=[]) {
    $request=Incoming::create($uri,$method,[],[],[],[],$body);
    foreach ($headers as $k=>$v) { $request->headers->set($k,$v); }
    $before=app('request'); app()->instance('request',$request);
    try { return app('router')->dispatch($request); } finally { app()->instance('request',$before); }
};
$hook=static function(string $id,string $env='live',?string $secret=null,?string $store=null) use($http) {
    $body=json_encode(['deliveryId'=>'d1','type'=>'InvoiceSettled','storeId'=>$store??"$env-store",'invoiceId'=>$id]);
    try { return $http('POST',"/btcpay/webhook/$env",$body,['BTCPay-Sig'=>'sha256='.hash_hmac('sha256',$body,$secret??"$env-secret")])->getStatusCode(); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); }
};
$row=static fn(Invoice $invoice)=>(array)DB::table('paywarr_btcpay_attempts')->where('invoice_id',$invoice->id)->orderByDesc('id')->first();
$start=static function(Invoice $invoice) use($plugin,$row): array { $link=$plugin()->pay($invoice,99); $r=$row($invoice); checkCrypto(str_ends_with($link,'/btcpay/checkout/'.$r['order_id']),'wrong checkout page'); return $r; };

// Off by default, diagnostic testnet excluded from invoice checkout, mainnet for the customer.
Auth::login($user);
$modes=collect($plugin()->getConfig())->firstWhere('name','checkout_mode');
checkCrypto($modes['default']==='disabled','mainnet is not off by default');
checkCrypto(array_keys($modes['options'])===['disabled','sandbox','mainnet'],'diagnostic testnet is selectable in checkout settings');
$mode('disabled'); checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'BTCPay offered while off');
$mode('testnet'); checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'testnet offered to a customer');
rejectsCrypto(fn()=>$plugin()->pay($makeInvoice(),99),'customer started a testnet payment');
$mode('mainnet'); $previousBtcFlag=getenv('PAYWARR_BTCPAY_LIVE_ENABLED');
putenv('PAYWARR_BTCPAY_LIVE_ENABLED=0');
checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'mainnet offered without deployment authorization');
rejectsCrypto(fn()=>$plugin()->pay($makeInvoice(),99),'mainnet checkout without deployment authorization');
putenv('PAYWARR_BTCPAY_LIVE_ENABLED=1');
checkCrypto($plugin()->canUseGateway(99,'USD','invoice'),'authorized mainnet not offered to the customer');
checkCrypto(!$plugin()->canUseGateway(99,'JPY','invoice'),'unsupported currency offered');

// A stale invoice quote must be rejected before the provider receives a creation request.
$inv=$makeInvoice(); $before=$n;
rejectsCrypto(fn()=>Runtime::begin($bp->fresh(),'live',['currency'=>$inv->currency_code,'price'=>'98.00'],
    (int)$inv->id,null,'https://shop.example/invoice'),'stale BTC quote accepted');
checkCrypto($n===$before&&DB::table('paywarr_btcpay_attempts')->where('invoice_id',$inv->id)->doesntExist(),
    'stale invoice quote reserved or contacted BTCPay');

// Paid exactly: one signed webhook records it, and any number more change nothing.
$inv=$makeInvoice(); $a=$start($inv); $id=$a['provider_id'];
checkCrypto($start($inv)['order_id']===$a['order_id'],'second checkout for the same invoice');
checkCrypto($http('GET','/btcpay/checkout/'.$a['order_id'])->isRedirect()&&$http('GET','/btcpay/admin')->isRedirect(),'payment pages open without login');
Auth::login($user); // the request above started its own, signed-out session
$pages=new \Paymenter\Extensions\Gateways\PaywarrBTCPay\CheckoutPages();
$status=static fn(array $r)=>$pages->status($r['order_id'])->getData(true);
checkCrypto($status($a)['phase']==='awaiting'&&$status($a)['payment']['amount']==='0.001'&&str_starts_with($status($a)['payment']['qr'],'data:image/svg'),'no payment instructions');
$page=$pages->index($a['order_id'])->getContent();
checkCrypto(str_contains($page,'data-btcpay')&&str_contains($page,$status($a)['payment']['address']),'checkout page incomplete');
Auth::login($other); rejectsCrypto(fn()=>$status($a),'payment shown to another customer'); Auth::login($user);
checkCrypto($hook($id,'live','wrong')===403&&$hook($id,'test','live-secret')===403,'forged webhook accepted');
checkCrypto($hook($id)===204&&$inv->fresh()->status==='pending','a webhook alone paid the invoice');
$pays($id,['exact'=>0.001],'Processing'); $hook($id);
checkCrypto($inv->fresh()->status==='pending'&&$status($a)['phase']==='confirming'&&$status($a)['payment']===null,'unconfirmed payment handled wrongly');
$confirmation=$status($a)['confirmation'];
checkCrypto($confirmation['received']==='0.001'&&!empty($confirmation['checked_at'])&&!$confirmation['unavailable'],'confirmation feedback missing');
$pays($id,['exact'=>0.001]);
checkCrypto($hook($id,'live',null,'another-store')===204&&$inv->fresh()->status==='pending','signed event for another store credited the invoice');
$down=true; checkCrypto($hook($id)===503,'failed check not asked for again'); $down=false;
for ($i=0;$i<3;$i++) { checkCrypto($hook($id)===204,'webhook refused'); Runtime::sweep(); Runtime::refresh($a['order_id']); }
checkCrypto($inv->fresh()->status==='paid'&&$inv->transactions()->count()===1&&(float)$inv->transactions()->first()->amount===99.0,'payment not recorded exactly once');
$done=$status($a);
checkCrypto($done['phase']==='credited','customer not told');
checkCrypto($done['receipt']['received']==='0.001'&&!empty($done['receipt']['completed_at'])&&
    !empty($done['receipt']['first_received_at'])&&$done['receipt']['transactions']===[hash('sha256','exact')],'live receipt incomplete');
$finished=$done['receipt']['completed_at'];
$hook($id); Runtime::refresh($a['order_id']);
checkCrypto($status($a)['receipt']['completed_at']===$finished,'duplicate delivery changed completion time');

// A lost webhook is recovered by the existing scheduled reconciliation.
$inv=$makeInvoice(); $a=$start($inv); $pays($a['provider_id'],['lost-webhook'=>0.001]);
DB::table('paywarr_btcpay_attempts')->where('order_id',$a['order_id'])->update(['last_checked_at'=>now()->subMinutes(2)]);
Runtime::sweep();
checkCrypto($inv->fresh()->status==='paid'&&$inv->transactions()->count()===1,'minute sweep failed to recover missed webhook');

// The same transaction cannot pay a second invoice.
$inv=$makeInvoice(); $a=$start($inv); $pays($a['provider_id'],['exact'=>0.001]); $hook($a['provider_id']);
checkCrypto($inv->fresh()->status==='pending'&&$row($inv)['state']==='review'&&$inv->transactions()->count()===0,'transaction used twice');
rejectsCrypto(fn()=>$plugin()->pay($inv,99),'new checkout while a payment needs attention');

// Part, then the rest; too much; too little when time is up.
$inv=$makeInvoice(); $a=$start($inv); $pays($a['provider_id'],['p1'=>0.0004],'New','PaidPartial'); $hook($a['provider_id']);
checkCrypto($status($a)['phase']==='partial'&&$status($a)['payment']['amount']==='0.0006','rest not shown');
$pays($a['provider_id'],['p1'=>0.0004,'p2'=>0.0006]); $hook($a['provider_id']);
checkCrypto($inv->fresh()->status==='paid'&&$inv->transactions()->count()===1,'two part payments not recorded');
$inv=$makeInvoice(); $a=$start($inv); $pays($a['provider_id'],['over'=>0.0015],'Settled','PaidOver'); $hook($a['provider_id']);
checkCrypto($inv->fresh()->status==='paid'&&(float)$inv->transactions()->first()->amount===99.0&&str_contains($status($a)['notice'],'0.0005'),'overpayment handled wrongly');
$inv=$makeInvoice(); $a=$start($inv); $pays($a['provider_id'],['short'=>0.0004],'Expired','PaidPartial'); $hook($a['provider_id']);
checkCrypto($inv->fresh()->status==='pending'&&$row($inv)['state']==='review'&&$status($a)['payment']===null,'short payment handled wrongly');

// Time is up: a new checkout is possible, and a late payment to the old one waits for a person.
$inv=$makeInvoice(); $old=$start($inv); $server[$old['provider_id']]['invoice']['status']='Expired'; $hook($old['provider_id']);
checkCrypto($row($inv)['state']==='expired'&&$status($old)['phase']==='expired','not expired');
$new=$start($inv); checkCrypto($new['order_id']!==$old['order_id'],'expired checkout reused');
$pays($old['provider_id'],['late'=>0.001],'Expired','PaidLate'); $hook($old['provider_id']);
$late=Runtime::find($old['order_id']); $print=json_decode($late['observation_json'],true)['fingerprint'];
checkCrypto($late['state']==='review_ready'&&$inv->fresh()->status==='pending','late payment recorded by itself');
Runtime::approve($old['order_id'],$print,123);
checkCrypto($inv->fresh()->status==='paid','late payment could not be approved');
$pays($new['provider_id'],['double'=>0.001]); $hook($new['provider_id']);
checkCrypto($inv->transactions()->count()===1&&Runtime::find($new['order_id'])['state']==='review','double payment recorded twice');

// Provider failures must reach the native selectedMethod validation path, not leak provider data.
$failureInvoice=$makeInvoice(); $before=$n;
foreach (['transport','unauthorized','redirect','invalid_response'] as $createFailure) {
    try {
        \App\Helpers\ExtensionHelper::pay($bp->fresh(),$failureInvoice->fresh());
        throw new LogicException('failed provider returned a checkout');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $message=$e->errors()['selectedMethod'][0]??'';
        checkCrypto(str_contains($message,'contact support')&&!str_contains($message,'private-provider-fixture'),'unsafe or missing BTC customer feedback');
    }
    $failed=$row($failureInvoice);
    checkCrypto($failed['state']==='failed'&&$failed['active_key']===null&&
        json_decode($failed['observation_json'],true)['reason']===$createFailure,'BTC failure state or diagnostic incorrect');
    checkCrypto($failureInvoice->fresh()->status==='pending'&&$failureInvoice->transactions()->count()===0&&$n===$before,'failed BTC checkout credited or allocated instructions');
}
$createFailure=null;
$retried=$start($failureInvoice);
checkCrypto($retried['state']==='pending'&&$n===$before+1&&$start($failureInvoice)['order_id']===$retried['order_id'],'safe BTC retry failed');
// BTCPay away: nothing is stuck, and the next try works.
$inv=$makeInvoice(); $down=true; rejectsCrypto(fn()=>$plugin()->pay($inv,99),'checkout without a server'); $down=false;
$a=$start($inv); $set('live_store','other-store');
checkCrypto($status($a)['payment']===null,'address shown after the store changed'); $set('live_store','live-store');

// An invoice with an open Monero payment is left alone.
$inv=$makeInvoice(); $monero=(array)DB::table('paywarr_monero_live_attempts')->first();
DB::table('paywarr_monero_live_attempts')->where('id',$monero['id'])->update(['invoice_id'=>$inv->id]);
rejectsCrypto(fn()=>$plugin()->pay($inv,99),'Bitcoin offered on top of a Monero payment');
DB::table('paywarr_monero_live_attempts')->where('id',$monero['id'])->update(['invoice_id'=>$monero['invoice_id']]);

// Lightning only when it is turned on.
$set('lightning',true); $inv=$makeInvoice(); $a=$start($inv);
$lnQuote=$status($a)['payment'];
checkCrypto(str_starts_with((string)$lnQuote['lightning'],'lnbc')&&$lnQuote['lightning_amount']==='0.001'&&$lnQuote['lightning_remaining']>0&&$lnQuote['lightning_remaining']<=60,'Lightning quote missing or unsafe');
$lnId=$a['provider_id'];
$server[$lnId]['invoice']['expirationTime']=now()->timestamp-1;
$hook($lnId);
checkCrypto($status($a)['payment']['lightning']===null&&$status($a)['payment']['address']!==null,'expired Lightning envelope exposed or on-chain removed');
$server[$lnId]['invoice']['expirationTime']=now()->addMinutes(15)->timestamp;
$hook($lnId);
$lnSeen=json_decode(Runtime::find($a['order_id'])['observation_json'],true);
$lnSeen['lightning_observed_at']=now()->timestamp-61;
DB::table('paywarr_btcpay_attempts')->where('order_id',$a['order_id'])->update(['observation_json'=>json_encode($lnSeen)]);
checkCrypto($status($a)['payment']['lightning']===null,'stale Lightning quote exposed');
$hook($lnId);
checkCrypto($status($a)['payment']['lightning']!==null,'fresh Lightning quote did not recover');
$set('lightning',false);
checkCrypto($status($a)['payment']['lightning']===null&&$status($a)['payment']['address']!==null,'disabled Lightning remained visible');
checkCrypto(InvoicePolicy::address(json_decode($a['pin_json'],true)['address'],'live'),'fixture address');
checkCrypto(json_decode($a['pin_json'],true)['lightning_allowed']===true,'Lightning choice was not pinned');
$lnId=$a['provider_id'];
$server[$lnId]['methods'][1]['payments']=[['id'=>hash('sha256','lightning-paid'),'value'=>'0.001','status'=>'Settled','destination'=>$server[$lnId]['methods'][1]['destination']]];
$server[$lnId]['methods'][1]['due']='0'; $server[$lnId]['methods'][1]['totalPaid']='0.001';
$server[$lnId]['invoice']=array_replace($server[$lnId]['invoice'],['status'=>'Settled','paidAmount'=>'99.00']);
$hook($lnId); $hook($lnId);
checkCrypto($inv->fresh()->status==='paid'&&$inv->transactions()->count()===1,'enabled Lightning checkout did not settle once');
checkCrypto($status($a)['receipt']['transactions']===[],'Lightning hash displayed as on-chain transaction');
// A newly enabled gateway setting may not silently change a pre-existing on-chain-only checkout.
$inv=$makeInvoice(); $a=$start($inv); $id=$a['provider_id'];
checkCrypto(json_decode($a['pin_json'],true)['lightning_allowed']===false,'on-chain-only choice was not pinned');
$set('lightning',true);
$server[$id]['methods'][]=$server[$lnId]['methods'][1];
$server[$id]['invoice']=array_replace($server[$id]['invoice'],['status'=>'Settled','paidAmount'=>'99.00']);
$hook($id);
checkCrypto($inv->fresh()->status==='pending'&&$row($inv)['state']==='review'&&$inv->transactions()->count()===0,'unrequested Lightning credited an on-chain-only invoice');
$set('lightning',false);

// Testnet: staff only, its own server and key, and no trace on the invoice.
$mode('testnet'); $staff=\App\Models\User::query()->whereNotNull('role_id')->first()??tap($other,fn($u)=>$u->forceFill(['role_id'=>\App\Models\Role::query()->value('id')])->save())->fresh();
Auth::login($staff); $inv=$makeInvoice(); DB::table('invoices')->where('id',$inv->id)->update(['user_id'=>$staff->id]); $inv=$inv->fresh();
checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'diagnostic testnet offered to staff in checkout');
rejectsCrypto(fn()=>$plugin()->pay($inv,99),'staff started diagnostic testnet from an invoice');
$orderId=Runtime::begin($bp->fresh(),'test',['currency'=>'USD','price'=>'99.00'],null,(int)$staff->id,route('invoices.show',$inv));
$a=Runtime::find($orderId);
checkCrypto($a['environment']==='test'&&$a['invoice_id']===null&&str_starts_with(json_decode($a['pin_json'],true)['address'],'tb1'),'testnet mixed with mainnet');
$pays($a['provider_id'],['t'=>0.001],'Processing'); checkCrypto($hook($a['provider_id'],'test')===204,'test processing webhook refused');
$waiting=$status($a);
checkCrypto($walletCalls>0&&$waiting['confirmation']['progress']===null,'default counter did not attempt optional wallet lookup');
$observed=static fn()=>json_decode(Runtime::find($a['order_id'])['observation_json'],true);
checkCrypto($observed()['confirmation_diagnostic']==='not_found','missing wallet transaction not diagnosed');
$set('test_confirmations',false);
$beforeWallet=$walletCalls; $hook($a['provider_id'],'test');
checkCrypto($walletCalls===$beforeWallet&&$observed()['confirmation_diagnostic']==='disabled','explicit counter opt-out ignored');
$set('test_confirmations',true);
$tx=hash('sha256','t');
$wallet[$tx]=['transactionHash'=>$tx,'confirmations'=>'0','status'=>'Unconfirmed'];
$hook($a['provider_id'],'test');
checkCrypto($status($a)['confirmation']['progress']===['count'=>0,'required'=>6],'zero confirmations not rendered');
$wallet[$tx]['confirmations']='2'; $wallet[$tx]['status']='Confirmed';
$hook($a['provider_id'],'test');
checkCrypto($status($a)['confirmation']['progress']===['count'=>2,'required'=>6],'real wallet confirmations not used');
$server[$a['provider_id']]['invoice']['checkout']['speedPolicy']='LowMediumSpeed';
$hook($a['provider_id'],'test');
checkCrypto($status($a)['confirmation']['progress']===['count'=>2,'required'=>2]&&$status($a)['phase']==='confirming','invoice policy ignored or count incorrectly credited');
$wallet[$tx]['transactionHash']=str_repeat('a',64);
$hook($a['provider_id'],'test');
checkCrypto($status($a)['confirmation']['progress']===null&&$observed()['confirmation_diagnostic']==='invalid_response','wrong wallet transaction accepted or not diagnosed');
$wallet[$tx]['transactionHash']=$tx;
$walletDenied=true;
rejectsCrypto(fn()=>Runtime::client($bp->fresh(),'test')->checkWallet(),'wallet permission probe accepted denial');
checkCrypto($hook($a['provider_id'],'test')===204&&$status($a)['confirmation']['progress']===null,'optional wallet denial broke payment verification');
checkCrypto($observed()['confirmation_diagnostic']==='forbidden','wallet permission denial not diagnosed');
checkCrypto($inv->fresh()->status==='pending','wallet denial credited invoice');
$walletDenied=false;
checkCrypto(Runtime::client($bp->fresh(),'test')->checkWallet(),'wallet permission probe rejected readable wallet');
$hook($a['provider_id'],'test');
$second=hash('sha256','second-count');
$wallet[$second]=['transactionHash'=>$second,'confirmations'=>'1','status'=>'Confirmed'];
$progressClient=Runtime::client($bp->fresh(),'test');
$progressEvidence=['chain_only'=>true,'full'=>true,'chain_transactions'=>[$tx,$second]];
checkCrypto($progressClient->confirmationProgress($server[$a['provider_id']]['invoice'],$progressEvidence)===['count'=>1,'required'=>2],'multiple receipts must use the minimum count');
$beforeWallet=$walletCalls;
checkCrypto($progressClient->confirmationProgress($server[$a['provider_id']]['invoice'],array_replace($progressEvidence,['chain_only'=>false]))===null&&
    $walletCalls===$beforeWallet,'mixed or Lightning receipt looked up as on-chain');
checkCrypto($progressClient->confirmationProgress(['checkout'=>['speedPolicy'=>'unknown']],$progressEvidence)===null&&
    $walletCalls===$beforeWallet,'unknown policy guessed a confirmation target');
checkCrypto($waiting['phase']==='confirming'&&$waiting['payment']===null&&$waiting['confirmation']['received']==='0.001'&&str_contains($waiting['notice'],'invoice remains unpaid'),'test confirmation feedback incorrect');
$testPage=$pages->index($a['order_id'])->getContent();
checkCrypto(str_contains($testPage,'data-confirmation')&&str_contains($testPage,'0.001'),'confirmation feedback not rendered');
checkCrypto(str_contains($testPage,'data-poll-status')&&str_contains($testPage,'pw-crypto__signal-ring')&&strpos($testPage,'data-confirmation')<strpos($testPage,'data-receipt'),'live status or confirmation-first layout missing');
$down=true; Runtime::refresh($a['order_id']);
checkCrypto($status($a)['confirmation']['unavailable']&&$status($a)['confirmation']['progress']===null&&$status($a)['payment']===null,'stale provider check not identified');
$down=false;
$walletDenied=true; $beforeWallet=$walletCalls;
$pays($a['provider_id'],['t'=>0.001]); checkCrypto($hook($a['provider_id'],'test')===204,'test webhook refused');
$done=$status($a);
checkCrypto($done['confirmation']['complete']&&$done['confirmation']['progress']===null&&$walletCalls>$beforeWallet&&
    $observed()['confirmation_diagnostic']==='forbidden','wallet denial blocked settlement or invented completion count');
$walletDenied=false; $set('test_confirmations',false);
checkCrypto($done['receipt']['received']==='0.001'&&!empty($done['receipt']['completed_at'])&&
    $done['receipt']['first_received_at']===$waiting['receipt']['first_received_at']&&
    $done['receipt']['transactions']===[hash('sha256','t')],'test receipt incomplete');
checkCrypto($waiting['receipt']['completed_at']===null,'unconfirmed payment shown as completed');
checkCrypto(str_contains($pages->index($a['order_id'])->getContent(),$done['receipt']['completed_at']),'completion time absent after reload');
checkCrypto(Runtime::find($a['order_id'])['state']==='test_paid'&&$inv->fresh()->status==='pending'&&$inv->transactions()->count()===0,'test payment touched the invoice');
$adminPage=(new \Paymenter\Extensions\Gateways\PaywarrBTCPay\Pages())->index()->render();
checkCrypto(str_contains($adminPage,$a['order_id']),'admin page incomplete');
if (\Illuminate\Support\Facades\Schema::hasColumn('invoice_transactions','refunded_amount')) {
    checkCrypto(str_contains($adminPage,'data-btcpay-native-refunds'),'admin does not display native refund balance');
} else {
    checkCrypto(!str_contains($adminPage,'data-btcpay-native-refunds'),'old schema incorrectly reports refund balance');
}

// Sandbox: the same test coins, from the order to the active service. It needs its own switch and staff.
$previousSandbox=getenv('PAYWARR_BTCPAY_SANDBOX_ENABLED');
$order=static function() use($makeInvoice,$staff): array {
    $slug='sandbox-'.bin2hex(random_bytes(4));
    $category=\App\Models\Category::create(['name'=>'Sandbox','slug'=>$slug,'description'=>'']);
    $product=\App\Models\Product::create(['name'=>'Sandbox','slug'=>$slug,'description'=>'','category_id'=>$category->id]);
    $plan=$product->plans()->create(['name'=>'Month','type'=>'recurring','billing_period'=>1,'billing_unit'=>'month']);
    $o=\App\Models\Order::create(['user_id'=>$staff->id,'currency_code'=>'USD']);
    $service=\App\Models\Service::create(['order_id'=>$o->id,'product_id'=>$product->id,'plan_id'=>$plan->id,'user_id'=>$staff->id,'currency_code'=>'USD','quantity'=>1,'price'=>'99.00','status'=>'pending']);
    $invoice=$makeInvoice(); DB::table('invoices')->where('id',$invoice->id)->update(['user_id'=>$staff->id]);
    $invoice->items()->first()->update(['reference_type'=>\App\Models\Service::class,'reference_id'=>$service->id]);
    return [$invoice->fresh(),$service];
};
[$inv,$service]=$order(); $mode('sandbox');
putenv('PAYWARR_BTCPAY_SANDBOX_ENABLED'); putenv('PAYWARR_BTCPAY_LIVE_ENABLED');
checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'sandbox without its switch');
putenv('PAYWARR_BTCPAY_SANDBOX_ENABLED=1'); putenv('PAYWARR_BTCPAY_LIVE_ENABLED=1');
checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'both switches accepted');
$mode('mainnet'); checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'mainnet open on a sandbox installation');
$mode('sandbox'); putenv('PAYWARR_BTCPAY_LIVE_ENABLED');
Auth::login($user); checkCrypto(!$plugin()->canUseGateway(99,'USD','invoice'),'sandbox offered to a customer'); Auth::login($staff);
$set('test_required_confirmations','1'); $set('test_confirmations',true);
$sandboxHash=hash('sha256','sand');
$wallet[$sandboxHash]=['transactionHash'=>$sandboxHash,'confirmations'=>'0','status'=>'Unconfirmed'];
$a=Runtime::find(basename($plugin()->pay($inv,99)));
checkCrypto($a['environment']==='test'&&(int)$a['invoice_id']===$inv->id&&str_starts_with($status($a)['payment']['address'],'tb1')&&
    $server[$a['provider_id']]['invoice']['checkout']['speedPolicy']==='MediumSpeed','sandbox checkout wrong');
checkCrypto(basename($plugin()->pay($inv,99))===$a['order_id'],'second sandbox checkout for the same invoice');
$pays($a['provider_id'],['sand'=>0.001],'Processing'); $hook($a['provider_id'],'test');
checkCrypto($service->fresh()->status==='pending'&&$inv->fresh()->status==='pending','service active before confirmation');
checkCrypto($status($a)['confirmation']['progress']===['count'=>0,'required'=>1],'one-confirmation invoice does not show zero');
$readEvidence=require '/crypto-invoice-evidence.php';
$pendingEvidence=$readEvidence((int)$inv->id);
checkCrypto($pendingEvidence['invoice_status']==='pending'&&$pendingEvidence['native_transactions']===0&&$pendingEvidence['attempts']['BTC'][0]['sandbox_credit_claims']===0&&$pendingEvidence['attempts']['BTC'][0]['live_credit_claims']===0&&$pendingEvidence['attempts']['BTC'][0]['recorded_confirmations']===0,'local pending BTC evidence incorrect');
$wallet[$sandboxHash]['confirmations']='1'; $wallet[$sandboxHash]['status']='Confirmed';
$pays($a['provider_id'],['sand'=>0.001]); $activated=0;
\Illuminate\Support\Facades\Event::listen(\App\Events\Invoice\Paid::class,static function($e) use(&$activated,$inv) { if ($e->invoice->id===$inv->id) { $activated++; } });
putenv('PAYWARR_BTCPAY_SANDBOX_ENABLED'); $hook($a['provider_id'],'test');
checkCrypto($inv->fresh()->status==='pending','sandbox recorded while switched off');
putenv('PAYWARR_BTCPAY_SANDBOX_ENABLED=1');
for ($i=0;$i<3;$i++) { $hook($a['provider_id'],'test'); Runtime::sweep(); }
checkCrypto($inv->fresh()->status==='paid'&&$inv->transactions()->count()===1&&$service->fresh()->status==='active'&&$activated===1,'sandbox did not activate the service exactly once: '.json_encode([$inv->fresh()->status,$inv->transactions()->count(),$service->fresh()->status,$activated,$row($inv)['state'],$row($inv)['observation_json']]));
$done=$status($a); $beforeWallet=$walletCalls;
checkCrypto($done['label']===__('Invoice paid')&&$done['confirmation']['complete']&&$done['confirmation']['progress']===['count'=>1,'required'=>1],'sandbox completed confirmation missing');
$completedPage=$pages->index($a['order_id'])->getContent();
checkCrypto(str_contains($completedPage,'data-paid')&&str_contains($completedPage,'pw-crypto__signal-check')&&str_contains($completedPage,'data-block-count>1</span>')&&$walletCalls===$beforeWallet,'completed counter absent after reload or provider polled');
checkCrypto(DB::table('paywarr_crypto_credit_claims')->where('order_id',$a['order_id'])->value('provider')==='btcpay_sandbox','sandbox not marked in the claims');
$paidEvidence=$readEvidence((int)$inv->id);
checkCrypto($paidEvidence['invoice_status']==='paid'&&$paidEvidence['native_transactions']===1&&($paidEvidence['service_status_counts']['active']??0)===1&&$paidEvidence['attempts']['BTC'][0]['matching_native_transactions']===1&&$paidEvidence['attempts']['BTC'][0]['credit_claims']===1&&$paidEvidence['attempts']['BTC'][0]['sandbox_credit_claims']===1&&$paidEvidence['attempts']['BTC'][0]['live_credit_claims']===0&&$paidEvidence['attempts']['BTC'][0]['local_attempt_id']===$pendingEvidence['attempts']['BTC'][0]['local_attempt_id']&&$paidEvidence['attempts']['BTC'][0]['recorded_confirmations']===1,'local paid BTC evidence incorrect');
checkCrypto(!str_contains(json_encode($paidEvidence),$a['order_id'])&&!str_contains(json_encode($paidEvidence),$sandboxHash),'evidence leaked provider identifiers');
require __DIR__.'/reservation-race.php';
// A plain test payment made before can never be recorded afterwards.
rejectsCrypto(fn()=>Runtime::approve(DB::table('paywarr_btcpay_attempts')->where('state','test_paid')->value('order_id'),str_repeat('0',64),123),'plain test recorded');
putenv($previousSandbox===false?'PAYWARR_BTCPAY_SANDBOX_ENABLED':'PAYWARR_BTCPAY_SANDBOX_ENABLED='.$previousSandbox);
$mode('disabled'); Auth::login($user);
putenv($previousBtcFlag===false?'PAYWARR_BTCPAY_LIVE_ENABLED':'PAYWARR_BTCPAY_LIVE_ENABLED='.$previousBtcFlag);
echo "BTCPAY-AUTOMATIC-INTEGRATION-OK\n";
