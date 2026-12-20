<?php

declare(strict_types=1);

use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;
use Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayRuntime;
use Paymenter\Extensions\Gateways\PaywarrCrypto\PaywarrCrypto;

function checkCrypto(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function rejectsCrypto(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable) {
        return;
    }
    throw new RuntimeException($message);
}
if (DB::connection()->getDriverName() === 'sqlite') {
    DB::connection()->getPdo()->exec('PRAGMA busy_timeout = 10000');
}

$gateway = Gateway::create(['name' => 'Crypto test', 'type' => 'gateway', 'extension' => 'PaywarrCrypto', 'enabled' => true]);
foreach (['api_url' => 'https://bitcart.example/api', 'checkout_url' => 'https://checkout.example',
    'store_id' => 'shop-1', 'checkout_mode' => 'disabled'] as $key => $value) {
    $gateway->settings()->create(['key' => $key, 'value' => $value]);
}
$gateway->settings()->create(['key' => 'api_token', 'value' => 'fake-token', 'encrypted' => false]);
rejectsCrypto(fn () => GatewayRuntime::settings($gateway->fresh()), 'plaintext token accepted');
$gateway->settings()->where('key', 'api_token')->firstOrFail()->update(['value' => 'fake-token', 'encrypted' => true]);
$token = $gateway->settings()->where('key', 'api_token')->firstOrFail();
checkCrypto(DB::table('settings')->where('id', $token->id)->value('value') !== 'fake-token', 'token not encrypted at rest');
checkCrypto(GatewayRuntime::settings($gateway->fresh())['api_token'] === 'fake-token', 'encrypted token not readable');
$plugin = new PaywarrCrypto(GatewayRuntime::settings($gateway->fresh()));
checkCrypto(!$plugin->canUseGateway(99, 'USD', 'invoice'), 'disabled gateway offered');
$plugin->boot();
// This fixture creates the gateway after Laravel's normal provider boot. Refresh the
// named-route lookup just as Laravel does at the end of application boot.
app('router')->getRoutes()->refreshNameLookups();
app('router')->getRoutes()->refreshActionLookups();
checkCrypto(app('router')->has('extensions.paywarr-crypto.notify'), 'callback route not registered');
checkCrypto(str_contains(\Illuminate\Support\Facades\URL::signedRoute('extensions.paywarr-crypto.notify', ['orderId' => 'pw-test']), 'signature='), 'callback signing failed');
echo "Crypto gateway configuration and route registration OK\n";

$user = User::create(['first_name' => 'Crypto', 'last_name' => 'Customer', 'email' => 'crypto-customer@example.com',
    'password' => bcrypt('Crypto-test-pass-12345'), 'email_verified_at' => now()]);
$other = User::create(['first_name' => 'Other', 'last_name' => 'Customer', 'email' => 'other-crypto@example.com',
    'password' => bcrypt('Crypto-test-pass-12345'), 'email_verified_at' => now()]);
checkCrypto(!CryptoPages::canView($user) && !CryptoPages::canApprove($user), 'customer has operator permissions');

$makeInvoice = static function () use ($user): Invoice {
    $invoice = new Invoice(['user_id' => $user->id, 'currency_code' => 'USD', 'status' => 'pending', 'due_at' => now()->addDay()]);
    $invoice->send_create_email = false;
    $invoice->save();
    $invoice->items()->create(['price' => '99.00', 'quantity' => 1, 'description' => 'Crypto test']);
    return $invoice;
};
$invoice = $makeInvoice();
$remote = [];
$creates = 0;
Http::preventStrayRequests();
Http::fake(['https://bitcart.example/api/*' => function (Request $request) use (&$remote, &$creates) {
    checkCrypto($request->hasHeader('Authorization', 'Bearer fake-token'), 'missing API token');
    if (str_contains($request->url(), '/stores/shop-1')) {
        return Http::response(['id' => 'shop-1']);
    }
    if (str_contains($request->url(), '/invoices?')) {
        return Http::response(['result' => []]);
    }
    if ($request->method() === 'POST' && str_contains($request->url(), '/invoices/order_id/')) {
        $creates++;
        $data = $request->data();
        checkCrypto($data['price'] === '99.00' && $data['currency'] === 'USD', 'incorrect fiat quote');
        checkCrypto(str_contains($data['notification_url'], 'signature=') && str_contains($data['redirect_url'], 'checkPayment=true'), 'missing signed callback/return');
        $id = 'bc-' . $creates;
        $remote[$id] = [
            'id' => $id, 'store_id' => $data['store_id'], 'order_id' => $data['order_id'],
            'price' => $data['price'], 'currency' => $data['currency'], 'status' => 'pending',
            'exception_status' => 'none',
            'payments' => [['id' => 'method-1', 'symbol' => 'BTC', 'amount' => '0.001',
                'required_confirmations' => 2, 'confirmations' => 0, 'is_used' => false, 'lightning' => false,
                'payment_address' => $creates >= 3 ? 'btc-test-' . $creates : 'test-receiving-address',
                'currency' => 'btc', 'contract' => null, 'wallet' => ['network' => 'bip122:test']]],
        ];
        return Http::response($remote[$id]);
    }
    $id = basename($request->url());
    return Http::response($remote[$id] ?? [], isset($remote[$id]) ? 200 : 404);
}]);
checkCrypto($plugin->testConfig(), 'store/token probe failed');
Auth::login($user);
rejectsCrypto(fn () => $plugin->pay($invoice, 99), 'disabled checkout succeeded');
$gateway->settings()->where('key', 'checkout_mode')->firstOrFail()->update(['value' => 'manual_review']);
$plugin = new PaywarrCrypto(GatewayRuntime::settings($gateway->fresh()));
checkCrypto(!$plugin->canUseGateway(99, 'USD', 'invoice'), 'retired Bitcart offered despite old configuration');
Auth::login($other);
rejectsCrypto(fn () => $plugin->pay($invoice, 99), 'cross-account checkout succeeded');
Auth::login($user);
rejectsCrypto(fn () => $plugin->pay($invoice, 99), 'retired Bitcart accepted new checkout');
checkCrypto($creates === 0, 'retired Bitcart contacted provider');
echo "Retired Bitcart checkout blocked\n";

// Seed historical attempts through the internal coordinator to retain settlement coverage.
$seedLegacyBitcart = static function (Invoice $invoice) use ($gateway): string {
    $record = $gateway->fresh();
    $config = GatewayRuntime::settings($record);
    $client = \Paymenter\Extensions\Gateways\PaywarrCrypto\BitcartClient::http(
        \Paymenter\Extensions\Gateways\PaywarrCrypto\AdminConfig::settings($config)
    );
    $bitcoin = ($config['checkout_mode'] ?? null) === 'bitcoin_auto'
        ? \Paymenter\Extensions\Gateways\PaywarrCrypto\BitcoinRpc::configured() : null;
    return (new \Paymenter\Extensions\Gateways\PaywarrCrypto\AttemptCoordinator(
        new \Paymenter\Extensions\Gateways\PaywarrCrypto\DatabaseAttemptStore(), $client
    ))->begin((int) $record->id, (int) $invoice->id,
        \Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy::quote($invoice->currency_code, $invoice->remaining),
        static fn (string $orderId) => [
            'notification_url' => \Illuminate\Support\Facades\URL::signedRoute('extensions.paywarr-crypto.notify', ['orderId' => $orderId]),
            'redirect_url' => route('invoices.show', $invoice) . '?checkPayment=true',
        ], $bitcoin);
};
checkCrypto($seedLegacyBitcart($invoice) === 'https://checkout.example/i/bc-1', 'invalid hosted checkout');
echo "Crypto hosted checkout OK\n";
checkCrypto($seedLegacyBitcart($invoice) === 'https://checkout.example/i/bc-1' && $creates === 1, 'duplicate provider invoice');
$attempt = DB::table('paywarr_crypto_attempts')->where('invoice_id', $invoice->id)->first();
checkCrypto($attempt->state === 'pending' && $attempt->provider_id === 'bc-1', 'attempt not bound');
rejectsCrypto(fn () => GatewayRuntime::approve($attempt->order_id, 'tx-1'), 'pending invoice credited');
$remote['bc-1'] += ['payment_id' => 'method-1', 'sent_amount' => '0.001', 'sent_price' => '99.00',
    'effective_price' => '99.00', 'paid_date' => '2026-12-14T17:00:00Z', 'tx_hashes' => ['tx-1'],
    'transactions' => [['tx_hash' => 'tx-1', 'amount' => '0.001']]];
$remote['bc-1']['status'] = 'complete';
$remote['bc-1']['payments'][0]['confirmations'] = 2;
$remote['bc-1']['payments'][0]['is_used'] = true;
GatewayRuntime::notify($attempt->order_id);
GatewayRuntime::sweep();
checkCrypto(DB::table('paywarr_crypto_attempts')->where('id', $attempt->id)->value('state') === 'evidence_ready', 'evidence not persisted');
checkCrypto($invoice->fresh()->status === 'pending' && $invoice->transactions()->count() === 0, 'automatic credit occurred');
rejectsCrypto(fn () => GatewayRuntime::approve($attempt->order_id, 'wrong-tx'), 'wrong reference credited');
$review = GatewayRuntime::history(1)[0];
checkCrypto($review[7]['coin_amount'] === '0.001' && $review[7]['receiving_address'] === 'test-receiving-address', 'operator sees settlement details');
$oldFingerprint = $review[7]['fingerprint'];
$remote['bc-1']['payments'][0]['payment_address'] = 'changed-address';
rejectsCrypto(fn () => GatewayRuntime::approve($attempt->order_id, 'tx-1', 123, $oldFingerprint), 'stale approval accepted');
checkCrypto($invoice->fresh()->status === 'pending', 'stale review credited invoice');
$remote['bc-1']['payments'][0]['payment_address'] = 'test-receiving-address';
GatewayRuntime::notify($attempt->order_id);
GatewayRuntime::sweep();
GatewayRuntime::approve($attempt->order_id, 'tx-1', 123, GatewayRuntime::history(1)[0][7]['fingerprint']);
GatewayRuntime::approve($attempt->order_id, 'tx-1', 123);
checkCrypto($invoice->fresh()->status === 'paid' && $invoice->transactions()->count() === 1, 'native credit did not settle once');
checkCrypto((int) $invoice->transactions()->firstOrFail()->gateway_id === (int) $gateway->id, 'wrong gateway instance credited');
checkCrypto((int) DB::table('paywarr_crypto_attempts')->where('id', $attempt->id)->value('approved_by') === 123, 'missing reviewer audit');

// A reused chain reference must not credit a second invoice.
$invoice2 = $makeInvoice();
$seedLegacyBitcart($invoice2);
$attempt2 = DB::table('paywarr_crypto_attempts')->where('invoice_id', $invoice2->id)->first();
$remote['bc-2'] = array_replace($remote['bc-1'], ['id' => 'bc-2', 'order_id' => $attempt2->order_id]);
GatewayRuntime::notify($attempt2->order_id);
GatewayRuntime::sweep();
rejectsCrypto(fn () => GatewayRuntime::approve($attempt2->order_id, 'tx-1'), 'transaction reference reused');
checkCrypto($invoice2->fresh()->status === 'pending' && $invoice2->transactions()->count() === 0, 'second invoice credited');
checkCrypto(DB::table('paywarr_crypto_attempts')->where('id', $attempt2->id)->value('state') === 'evidence_ready', 'failed credit not rolled back');

// Native Bitcoin auto approval: fake Bitcart and Core RPC, real invoice/database.
putenv('PAYWARR_CRYPTO_BITCOIN_AUTO=1');
putenv('PAYWARR_CRYPTO_BITCOIN_RPC_URL=https://bitcoin.example/wallet/watch');
putenv('PAYWARR_CRYPTO_BITCOIN_RPC_USER=test-user');
putenv('PAYWARR_CRYPTO_BITCOIN_RPC_PASSWORD=test-password');
$gateway->settings()->where('key', 'checkout_mode')->firstOrFail()->update(['value' => 'bitcoin_auto']);
$plugin = new PaywarrCrypto(GatewayRuntime::settings($gateway->fresh()));
$txid = str_repeat('a', 64);
$block = str_repeat('b', 64);
$script = '0014' . str_repeat('c', 40);
$chainHeight = 100;
$nodeConfirmations = 0;
$nodeValue = 0.0009;
Http::fake(['https://bitcoin.example/wallet/watch' => function (Request $request) use (&$chainHeight, &$nodeConfirmations, &$nodeValue, $txid, $block, $script) {
    $data = $request->data();
    $result = match ($data['method']) {
        'getblockchaininfo' => ['chain' => 'main', 'initialblockdownload' => false, 'blocks' => $chainHeight, 'headers' => $chainHeight],
        'getwalletinfo' => ['private_keys_enabled' => false],
        'getaddressinfo' => ['ismine' => true, 'scriptPubKey' => $script],
        'getrawtransaction' => ['txid' => $txid, 'blockhash' => $block, 'confirmations' => $nodeConfirmations,
            'vin' => [['txid' => str_repeat('d', 64)]], 'vout' => [
                ['value' => $nodeValue, 'scriptPubKey' => ['hex' => $script]],
            ]],
        'getblockheader' => ['hash' => $block, 'height' => 101, 'confirmations' => $nodeConfirmations],
        default => throw new RuntimeException('Unexpected RPC call'),
    };
    return Http::response(['id' => $data['id'], 'error' => null, 'result' => $result]);
}]);
$invoice3 = $makeInvoice();
checkCrypto($seedLegacyBitcart($invoice3) === 'https://checkout.example/i/bc-3', 'automatic checkout not created');
$attempt3 = DB::table('paywarr_crypto_attempts')->where('invoice_id', $invoice3->id)->first();
checkCrypto(json_decode($attempt3->bitcoin_pin_json, true)['start_height'] === 100, 'original chain checkpoint missing');
$remote['bc-3'] += ['payment_id' => 'method-1', 'sent_amount' => '0.001', 'sent_price' => '99.00',
    'effective_price' => '99.00', 'paid_date' => '2026-12-14T17:00:00Z', 'tx_hashes' => [$txid],
    'transactions' => [['tx_hash' => $txid, 'amount' => '0.001']]];
$remote['bc-3']['status'] = 'complete';
$remote['bc-3']['payments'][0]['confirmations'] = 6;
$remote['bc-3']['payments'][0]['is_used'] = true;
$chainHeight = 106;
$nodeConfirmations = 6;
GatewayRuntime::notify($attempt3->order_id);
GatewayRuntime::sweep();
checkCrypto($invoice3->fresh()->status === 'pending', 'underpayment reported by node credited');
$nodeValue = 0.001;
putenv('PAYWARR_CRYPTO_BITCOIN_AUTO=0');
GatewayRuntime::notify($attempt3->order_id);
GatewayRuntime::sweep();
checkCrypto($invoice3->fresh()->status === 'pending', 'deployment kill switch ignored');
putenv('PAYWARR_CRYPTO_BITCOIN_AUTO=1');
GatewayRuntime::notify($attempt3->order_id);
$stats = GatewayRuntime::sweep();
checkCrypto($stats['auto_credited'] === 1 && $invoice3->fresh()->status === 'paid' && $invoice3->transactions()->count() === 1, 'automatic credit failed');
checkCrypto(DB::table('paywarr_crypto_attempts')->where('id', $attempt3->id)->value('approval_method') === 'bitcoin_core', 'automatic credit audit missing');
GatewayRuntime::notify($attempt3->order_id);
GatewayRuntime::sweep();
checkCrypto($invoice3->transactions()->count() === 1, 'automatic replay credited twice');
checkCrypto($invoice2->fresh()->status === 'pending', 'old manual attempt promoted to auto');
putenv('PAYWARR_CRYPTO_BITCOIN_AUTO=0');
echo "CRYPTO-INTEGRATION-OK\n";


// Separate BTCPay native gateway and testnet account, using real database models
// and HTTP fixtures matching Greenfield. No actual provider network calls.
$btcGateway = Gateway::create(['name'=>'BTCPay test','type'=>'gateway','extension'=>'PaywarrBTCPay','enabled'=>true]);
foreach (['checkout_mode'=>'disabled','test_url'=>'https://btc-test.example','test_store'=>'test-store',
    'live_url'=>'https://btc-live.example','live_store'=>'live-store'] as $key=>$value) {
    $btcGateway->settings()->create(['key'=>$key,'value'=>$value]);
}
$btcGateway->settings()->create(['key'=>'test_api_key','value'=>'fake-test-key','encrypted'=>false]);
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::client($btcGateway->fresh(),'test'),'plaintext BTCPay key accepted');
$btcGateway->settings()->where('key','test_api_key')->firstOrFail()->update(['value'=>'fake-test-key','encrypted'=>true]);
$btcGateway->settings()->create(['key'=>'live_api_key','value'=>'fake-live-key','encrypted'=>true]);
$btcPlugin = new \Paymenter\Extensions\Gateways\PaywarrBTCPay\PaywarrBTCPay(['checkout_mode'=>'disabled']);
checkCrypto(!$btcPlugin->canUseGateway(99,'USD','invoice'),'disabled BTCPay offered to customer');
$btcPlugin->boot();
app('router')->getRoutes()->refreshNameLookups();
app('router')->getRoutes()->refreshActionLookups();
checkCrypto(!app('router')->has('extensions.paywarr-btcpay.test'),'retired BTCPay test checkout route still registered');
checkCrypto(!\Paymenter\Extensions\Gateways\PaywarrBTCPay\Pages::canView($user),'customer allowed into BTCPay admin');

$btcRemote=[]; $btcMethods=[]; $btcCreates=0;
$fakeBtc=static function(Request $request)use(&$btcRemote,&$btcMethods,&$btcCreates){
    $test=str_contains($request->url(),'btc-test.example');
    $store=$test?'test-store':'live-store';
    checkCrypto($request->hasHeader('Authorization','token '.($test?'fake-test-key':'fake-live-key')),'wrong environment key');
    $address=$test?'tb1qrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrruy5w5d':'bc1qrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrkz0a07';
    if ($request->method()==='POST') {
        $btcCreates++; $data=$request->data(); $id='btc-'.$btcCreates;
        checkCrypto($data['checkout']['paymentMethods']===['BTC-CHAIN'],'unexpected payment methods');
        $btcRemote[$id]=['id'=>$id,'storeId'=>$store,'amount'=>$data['amount'],'paidAmount'=>'0',
            'currency'=>$data['currency'],'status'=>'New','additionalStatus'=>'None','metadata'=>$data['metadata'],'expirationTime'=>now()->addMinutes(15)->timestamp,
            'checkoutLink'=>($test?'https://btc-test.example':'https://btc-live.example').'/i/'.$id];
        $btcMethods[$id]=[['paymentMethodId'=>'BTC-CHAIN','currency'=>'BTC','destination'=>$address,
            'amount'=>'0.001','due'=>'0.001','totalPaid'=>'0','payments'=>[]]];
        return Http::response($btcRemote[$id]);
    }
    if (str_ends_with($request->url(),'/payment-methods')) { return Http::response($btcMethods[basename(dirname($request->url()))]); }
    if (str_ends_with($request->url(),'/invoices?take=1')) { return Http::response([]); }
    if (str_ends_with($request->url(),'/stores/'.$store)) { return Http::response(['id'=>$store]); }
    return Http::response($btcRemote[basename($request->url())]);
};
Http::fake(['https://btc-test.example/*'=>$fakeBtc,'https://btc-live.example/*'=>$fakeBtc]);
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::client($btcGateway->fresh(),'test')->check(),'test API check failed');
$liveBefore=[];
foreach (['invoices','invoice_transactions','services','paywarr_crypto_attempts','paywarr_crypto_credit_claims'] as $table) {
    $liveBefore[$table]=DB::table($table)->orderBy($table === 'paywarr_crypto_credit_claims' ? 'reference' : 'id')->get()->toJson();
}
$btcGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'testnet']);
$btcLink=\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::begin($btcGateway->fresh(),'test',['currency'=>'DKK','price'=>'99.00'],null,(int)$user->id,'https://paywarr.example/btcpay/admin');
$btcTest=DB::table('paywarr_btcpay_attempts')->where('environment','test')->first();
checkCrypto($btcLink===$btcTest->order_id&&$btcTest->checkout_url==='https://btc-test.example/i/btc-1','incorrect external test checkout');
checkCrypto($btcTest->invoice_id===null&&$btcTest->actor_id==$user->id,'test linked to real invoice');
$btcRemote['btc-1']['status']='Settled'; $btcRemote['btc-1']['paidAmount']='99.00';
$btcMethods['btc-1'][0]['due']='0'; $btcMethods['btc-1'][0]['totalPaid']='0.001';
$btcMethods['btc-1'][0]['payments']=[['id'=>str_repeat('e',64).':0','value'=>'0.001','status'=>'Settled','destination'=>$btcMethods['btc-1'][0]['destination']]];
$btcTestResult=\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::refresh($btcTest->order_id);
checkCrypto($btcTestResult['state']==='test_paid','external test payment not recognized');
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::approve($btcTest->order_id,json_decode($btcTestResult['observation_json'],true)['fingerprint'],123),'test payment credited');
foreach($liveBefore as $table=>$snapshot) {
    checkCrypto(DB::table($table)->orderBy($table === 'paywarr_crypto_credit_claims' ? 'reference' : 'id')->get()->toJson()===$snapshot,'test mutated live table '.$table);
}
$btcGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'manual_review']);
$btcPlugin=new \Paymenter\Extensions\Gateways\PaywarrBTCPay\PaywarrBTCPay(['checkout_mode'=>'manual_review']);
$btcInvoice=$makeInvoice(); Auth::login($other);
rejectsCrypto(fn()=>$btcPlugin->pay($btcInvoice,99),'BTCPay cross-account checkout accepted');
Auth::login($user);
checkCrypto(!$btcPlugin->canUseGateway(99,'USD','invoice'),'BTCPay offered with the retired setting');
rejectsCrypto(fn()=>$btcPlugin->pay($btcInvoice,99),'BTCPay accepted checkout with the retired setting');
checkCrypto($btcCreates===1,'refused BTCPay checkout contacted provider');
$btcGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'mainnet']);
$seedLegacyBtc = static fn()=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::begin(
    $btcGateway->fresh(),'live',['currency'=>'USD','price'=>'99.00'],(int)$btcInvoice->id,null,
    route('invoices.show',$btcInvoice).'?checkPayment=true');
$previousBtcFlag=getenv('PAYWARR_BTCPAY_LIVE_ENABLED');
putenv('PAYWARR_BTCPAY_LIVE_ENABLED=0');
rejectsCrypto($seedLegacyBtc,'live deployment gate ignored in legacy reconciliation fixture');
checkCrypto($btcCreates===1,'blocked Bitcoin checkout contacted provider');
putenv('PAYWARR_BTCPAY_LIVE_ENABLED=1');
$btcOrder=$seedLegacyBtc();
$btcLive=DB::table('paywarr_btcpay_attempts')->where('environment','live')->first();
checkCrypto($btcOrder===$btcLive->order_id&&$btcLive->checkout_url==='https://btc-live.example/i/btc-2','live checkout failed');
checkCrypto($seedLegacyBtc()===$btcOrder&&$btcCreates===2,'duplicate BTCPay invoice');
putenv($previousBtcFlag===false?'PAYWARR_BTCPAY_LIVE_ENABLED':'PAYWARR_BTCPAY_LIVE_ENABLED='.$previousBtcFlag);
// Automatic recording off: a person approves.
$btcGateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'disabled']);
$btcRemote['btc-2']['status']='Settled'; $btcRemote['btc-2']['paidAmount']='99.00';
$btcMethods['btc-2'][0]['due']='0'; $btcMethods['btc-2'][0]['totalPaid']='0.001';
$btcMethods['btc-2'][0]['payments']=[['id'=>$txid.'-0','value'=>'0.001','status'=>'Settled','destination'=>$btcMethods['btc-2'][0]['destination']]];
$result=\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::refresh($btcLive->order_id);
checkCrypto($result['state']==='review_ready'&&$btcInvoice->fresh()->status==='pending','unreviewed live credit');
$fp=json_decode($result['observation_json'],true)['fingerprint'];
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::approve($btcLive->order_id,$fp,123),'transaction already credited by Bitcart accepted');
checkCrypto($btcInvoice->fresh()->status==='pending','cross-provider duplicate credited');
$btcMethods['btc-2'][0]['payments'][0]['id']=str_repeat('f',64).'-0';
$result=\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::refresh($btcLive->order_id);
$fp=json_decode($result['observation_json'],true)['fingerprint'];
rejectsCrypto(fn()=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::approve($btcLive->order_id,str_repeat('0',64),123),'stale BTCPay approval');
\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::approve($btcLive->order_id,$fp,123);
\Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime::approve($btcLive->order_id,$fp,123);
checkCrypto($btcInvoice->fresh()->status==='paid'&&$btcInvoice->transactions()->count()===1,'native BTCPay credit failed');
checkCrypto((int)$btcInvoice->transactions()->firstOrFail()->gateway_id===(int)$btcGateway->id,'wrong BTCPay gateway credited');
$remote['bc-2']['tx_hashes']=[str_repeat('f',64)];
$remote['bc-2']['transactions']=[['tx_hash'=>str_repeat('f',64),'amount'=>'0.001']];
$gateway->settings()->where('key','checkout_mode')->firstOrFail()->update(['value'=>'manual_review']);
GatewayRuntime::notify($attempt2->order_id);
GatewayRuntime::sweep();
rejectsCrypto(fn()=>GatewayRuntime::approve($attempt2->order_id,str_repeat('f',64),123),'transaction already credited by BTCPay accepted');
checkCrypto($invoice2->fresh()->status==='pending','cross-provider duplicate credited by Bitcart');
echo "BTCPAY-INTEGRATION-OK\n";
