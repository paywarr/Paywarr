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
checkCrypto($plugin->canUseGateway(99, 'USD', 'invoice'), 'enabled checkout not offered');
Auth::login($other);
rejectsCrypto(fn () => $plugin->pay($invoice, 99), 'cross-account checkout succeeded');
Auth::login($user);
echo "Crypto ownership and opt-in checks OK\n";
checkCrypto($plugin->pay($invoice, 99) === 'https://checkout.example/i/bc-1', 'invalid hosted checkout');
echo "Crypto hosted checkout OK\n";
checkCrypto($plugin->pay($invoice, 99) === 'https://checkout.example/i/bc-1' && $creates === 1, 'duplicate provider invoice');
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
$plugin->pay($invoice2, 99);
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
checkCrypto($plugin->pay($invoice3, 99) === 'https://checkout.example/i/bc-3', 'automatic checkout not created');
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
// Sandbox must remain isolated even when live checkout is disabled.
$gateway->settings()->where('key', 'checkout_mode')->firstOrFail()->update(['value' => 'disabled']);
$role = \App\Models\Role::create(['name' => 'Crypto sandbox tester', 'permissions' => [
    'admin.invoices.viewAny', 'admin.invoice_transactions.viewAny', 'admin.gateways.update',
]]);
$other->role_id = $role->id;
$other->save();
$other->refresh();
checkCrypto(!\Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxPages::allowed($user), 'customer allowed into sandbox');
checkCrypto(\Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxPages::allowed($other), 'configured staff cannot use sandbox');
Auth::login($user);
rejectsCrypto(fn () => (new \Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxPages())->index(), 'customer can open sandbox');
Auth::login($other);
$liveBefore = [];
foreach (['invoices', 'invoice_transactions', 'services', 'paywarr_crypto_attempts'] as $table) {
    $liveBefore[$table] = DB::table($table)->orderBy('id')->get()->toJson();
}
$httpBefore = Http::recorded()->count();
$sandbox = new \Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxStore();
$reference = $sandbox->create((int) $other->id, '99.00', 'DKK');
checkCrypto($sandbox->find((int) $other->id, $reference)['state'] === 'pending', 'test checkout not pending');
checkCrypto($sandbox->find((int) $user->id, $reference) === null, 'sandbox data leaked across accounts');
rejectsCrypto(fn () => $sandbox->simulate((int) $user->id, $reference, 'success'), 'another account can simulate test payment');
checkCrypto($sandbox->simulate((int) $other->id, $reference, 'pending')['state'] === 'pending', 'pending simulation failed');
$paid = $sandbox->simulate((int) $other->id, $reference, 'success');
checkCrypto($paid['state'] === 'paid' && $paid['assessment'] === 'evidence_ready', 'success simulation failed');
checkCrypto($sandbox->simulate((int) $other->id, $reference, 'success') === $paid, 'test payment replay mutated final state');
rejectsCrypto(fn () => $sandbox->simulate((int) $other->id, $reference, 'failed'), 'terminal test state rewritten');
foreach (['underpayment', 'overpayment', 'expired', 'failed', 'wrong_invoice', 'provider_offline'] as $scenario) {
    $id = $sandbox->create((int) $other->id, '10.00', 'EUR');
    $result = $sandbox->simulate((int) $other->id, $id, $scenario);
    checkCrypto($result['state'] !== 'paid', 'invalid scenario marked paid');
}
checkCrypto(count($sandbox->history((int) $other->id)) === 7, 'sandbox history missing records');
checkCrypto($sandbox->history((int) $user->id) === [], 'other account sandbox history leaked');
rejectsCrypto(fn () => GatewayRuntime::approve($reference, 'sandbox-tx'), 'sandbox reference credited a real invoice');
foreach ($liveBefore as $table => $snapshot) {
    checkCrypto(DB::table($table)->orderBy('id')->get()->toJson() === $snapshot, 'sandbox mutated live table: ' . $table);
}
checkCrypto(Http::recorded()->count() === $httpBefore, 'sandbox contacted external provider');
checkCrypto(app('router')->has('extensions.paywarr-crypto.sandbox.simulate'), 'sandbox route missing');
$markup = view('paywarr-crypto::sandbox-checkout', [
    'payment' => $paid, 'scenarios' => \Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxSimulation::SCENARIOS,
    'errors' => new \Illuminate\Support\ViewErrorBag(),
])->render();
checkCrypto(str_contains($markup, 'TEST MODE') && str_contains($markup, $reference), 'sandbox checkout lacks test warning');
echo "CRYPTO-SANDBOX-INTEGRATION-OK\n";

echo "CRYPTO-INTEGRATION-OK\n";
