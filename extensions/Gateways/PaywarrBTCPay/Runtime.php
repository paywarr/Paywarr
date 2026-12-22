<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;
use Paymenter\Extensions\Gateways\PaywarrCrypto\InvoiceReservation;
use RuntimeException;

final class Runtime
{
    private const TABLE='paywarr_btcpay_attempts';

    public static function record(?int $id=null): Gateway
    {
        $q=Gateway::query()->where('extension','PaywarrBTCPay');
        if ($id!==null) { $q->whereKey($id); }
        $records=$q->limit(2)->get();
        if ($records->count()!==1) { throw new RuntimeException('BTCPay gateway missing or ambiguous'); }
        return $records->first();
    }

    public static function client(Gateway $gateway,string $environment): GreenfieldClient
    {
        if (!in_array($environment,['test','live'],true)) { throw new RuntimeException('Invalid environment'); }
        $values=self::settings($gateway);
        $key=$gateway->settings->firstWhere('key',$environment.'_api_key');
        if (!$key||!$key->encrypted||!is_string($key->value)||$key->value==='') {
            throw new RuntimeException('Encrypted API key required');
        }
        if (!empty($values['live_url'])&&!empty($values['test_url'])&&
            rtrim($values['live_url'],'/')===rtrim($values['test_url'],'/')) {
            throw new RuntimeException('Live and test require separate BTCPay instances');
        }
        return GreenfieldClient::http($values[$environment.'_url']??'', $values[$environment.'_store']??'', $key->value);
    }

    /** disabled, test or live. Anything else, such as a value from the retired version, is disabled. */
    public static function mode(array $config): string
    {
        // The two deployment switches exclude each other: with both on, neither is.
        $live=getenv('PAYWARR_BTCPAY_LIVE_ENABLED')==='1'; $sandbox=getenv('PAYWARR_BTCPAY_SANDBOX_ENABLED')==='1';
        return match ($config['checkout_mode']??null) {
            'testnet'=>'test',
            'sandbox'=>$sandbox&&!$live?'test':'disabled',
            'mainnet'=>$live&&!$sandbox?'live':'disabled',
            default=>'disabled',
        };
    }

    /** May a payment on this network pay an invoice? Plain testnet never does. */
    public static function settles(array $config,string $environment): bool
    {
        return self::mode($config)===$environment&&($environment==='live'||($config['checkout_mode']??null)==='sandbox');
    }

    /** The customer's own invoice is bound to the attempt. A plain test has none. */
    public static function bound(array $row): bool { return !empty($row['invoice_id']); }

    /** Confirmations BTCPay must see on-chain. Unknown or missing values give the safest choice. */
    public static function confirmations(array $config,string $environment): int
    {
        $chosen=(int)($config[$environment.'_required_confirmations']??0);
        return isset(GreenfieldClient::SPEED[$chosen])?$chosen:max(array_keys(GreenfieldClient::SPEED));
    }

    /** Display-only lookup; existing explicit opt-outs are respected. */
    public static function confirmationCounterEnabled(array $config,string $environment): bool
    {
        return filter_var($config[$environment.'_confirmations']??true,FILTER_VALIDATE_BOOLEAN);
    }

    public static function settings(Gateway $gateway): array
    {
        return ExtensionHelper::settingsToArray($gateway->settings);
    }

    /** Saved encrypted, or not at all. */
    public static function secret(string $environment,?Gateway $gateway=null): string
    {
        $row=($gateway??self::record())->settings->firstWhere('key',$environment.'_webhook_secret');
        return $row&&$row->encrypted&&is_string($row->value)?$row->value:'';
    }

    /** Start a checkout, or return the open one. Gives the attempt's own reference. */
    public static function begin(Gateway $gateway,string $environment,array $quote,?int $invoiceId,?int $actorId,string $return): string
    {
        if (($environment==='live'&&($invoiceId===null||$invoiceId<1||$actorId!==null))||
            ($environment==='test'&&($actorId===null||$actorId<1||($invoiceId!==null&&$invoiceId<1)))||
            !in_array($environment,['live','test'],true)) { throw new RuntimeException('Invalid checkout context'); }
        $settings=self::settings($gateway);
        if (!$gateway->enabled||self::mode($settings)!==$environment||self::settles($settings,$environment)!==($invoiceId!==null)) { throw new RuntimeException('Checkout disabled for this network'); }
        $quote=CheckoutPolicy::quote($quote['currency'],$quote['price']);
        $client=self::client($gateway,$environment);
        $active=$invoiceId!==null?$environment.':'.$gateway->id.':'.$invoiceId:null;
        // Reconcile expired attempts before acquiring the invoice lock: no HTTP inside the reservation transaction.
        if ($active!==null) {
            foreach (self::earlier($invoiceId,$active)->where('state','expired')->pluck('order_id') as $expired) {
                self::refresh($expired);
            }
        }
        $order='pwbtc-'.$environment.'-'.bin2hex(random_bytes(24));
        $snapshot=$quote+['gateway_id'=>$gateway->id,'environment'=>$environment,'invoice_id'=>$invoiceId,
            'actor_id'=>$actorId,'store_id'=>$client->storeId,'server_url'=>$client->url];
        $reserved=DB::transaction(static function()use($invoiceId,$active,$quote,$snapshot,$order,$environment,$gateway) {
            if ($active!==null) {
                // MoneroPay reserves under this same native invoice lock. Check and insert together.
                $invoice=InvoiceReservation::lock($invoiceId);
                if ($invoice->status!==Invoice::STATUS_PENDING||
                    CheckoutPolicy::quote($invoice->currency_code,$invoice->remaining)!==$quote) {
                    throw new RuntimeException('Invoice balance changed');
                }
                $fresh=self::record((int)$gateway->id);
                $client=self::client($fresh,$environment);
                if (!$fresh->enabled||!self::settles(self::settings($fresh),$environment)||
                    $client->url!==$snapshot['server_url']||$client->storeId!==$snapshot['store_id']) {
                    throw new RuntimeException('Checkout configuration changed');
                }
                self::clear($invoiceId,$active);
                $row=DB::table(self::TABLE)->where('active_key',$active)->first();
                if ($row!==null) {
                    foreach ($snapshot as $k=>$v) {
                        if ((string)$row->$k!==(string)$v) { throw new RuntimeException('Original quote or configuration changed'); }
                    }
                    if ($row->state!=='pending') { throw new RuntimeException('Attempt requires review'); }
                    return $row->order_id;
                }
            }
            if (DB::table(self::TABLE)->insertOrIgnore($snapshot+['order_id'=>$order,'active_key'=>$active,'state'=>'creating',
                'created_at'=>now(),'updated_at'=>now()])!==1) { throw new RuntimeException('Cannot persist checkout'); }
            return $order;
        });
        if ($reserved!==$order) { return $reserved; }
        $mine=DB::table(self::TABLE)->where('order_id',$order)->where('state','creating');
        try {
            $lightning=(bool)($settings['lightning']??false);
            $remote=$client->create($snapshot+['order_id'=>$order],$return,$lightning,self::confirmations($settings,$environment));
            $expires=$remote['expirationTime']??null;
            if (!is_int($expires)||$expires<=now()->timestamp) { throw new RuntimeException('Invalid expiration'); }
            $methods=$client->methods($remote['id']);
            $pin=InvoicePolicy::pin($methods,$environment,$lightning);
            $row=['provider_id'=>$remote['id'],'pin_json'=>json_encode($pin,JSON_THROW_ON_ERROR)]+$snapshot+['order_id'=>$order];
            $seen=InvoicePolicy::assess($row,$remote,$methods);
            if (!empty($seen['lightning'])) { $seen['lightning_observed_at']=now()->timestamp; }
            if ($seen['state']!=='pending'||$seen['payments']!==[]) { throw new RuntimeException('Unexpected new invoice'); }
            if ($mine->update(['provider_id'=>$remote['id'],'checkout_url'=>$remote['checkoutLink'],'pin_json'=>$row['pin_json'],
                'address_hash'=>hash('sha256',$pin['address']),'observation_json'=>json_encode($seen,JSON_THROW_ON_ERROR),
                'expires_at'=>$expires,'state'=>'pending','last_checked_at'=>now(),'updated_at'=>now()])!==1) {
                throw new RuntimeException('Checkout binding changed');
            }
            return $order;
        } catch (\Throwable $error) {
            // The address was never shown, so nobody can have paid it: a new try is safe.
            DB::table(self::TABLE)->where('order_id',$order)->where('state','creating')
                ->update(['state'=>'failed','active_key'=>null,'observation_json'=>json_encode(['reason'=>GreenfieldClient::diagnostic($error)],JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            throw new RuntimeException('Checkout could not be created');
        }
    }

    /** No second checkout while an earlier one, here or in another crypto gateway, may hold money. */
    private static function clear(int $invoiceId,string $active): void
    {
        foreach (['paywarr_crypto_attempts','paywarr_monero_live_attempts'] as $other) {
            if (Schema::hasTable($other)&&DB::table($other)->where('invoice_id',$invoiceId)->exists()) {
                throw new RuntimeException('Previous crypto attempt requires reconciliation');
            }
        }
        if (self::earlier($invoiceId,$active)->whereNotIn('state',['expired','failed','credited'])->exists()) {
            throw new RuntimeException('Earlier payment requires review');
        }
    }

    private static function earlier(int $invoiceId,string $active)
    {
        return DB::table(self::TABLE)->where('invoice_id',$invoiceId)
            ->where(fn($q)=>$q->whereNull('active_key')->orWhere('active_key','!=',$active));
    }

    public static function find(string $order): ?array
    {
        $r=DB::table(self::TABLE)->where('order_id',$order)->first();
        return $r?(array)$r:null;
    }

    public static function history(?int $actorId=null): array
    {
        return self::historyQuery($actorId)->limit(100)->get()->map(static fn($r)=>(array)$r)->all();
    }

    public static function historyQuery(?int $actorId=null)
    {
        return DB::table(self::TABLE)->where(function ($q) use ($actorId) {
            $q->where('environment','live');
            if ($actorId!==null) { $q->orWhere(fn($test)=>$test->where('environment','test')->where('actor_id',$actorId)); }
        })->orderByDesc('id');
    }

    /** Read the invoice from BTCPay itself. Neither the browser nor a webhook is evidence of payment. */
    public static function refresh(string $order): array
    {
        $row=self::find($order)??throw new RuntimeException('Unknown attempt');
        if (!in_array($row['state'],['pending','review_ready','expired','review'],true)||!$row['provider_id']) { return $row; }
        $old=json_decode($row['observation_json']??'null',true);
        try {
            $gateway=self::record((int)$row['gateway_id']);
            $client=self::client($gateway,$row['environment']);
            if ($client->url!==$row['server_url']||$client->storeId!==$row['store_id']) {
                $result=['state'=>'review','reason'=>'configuration_changed'];
            } else {
                $remote=$client->fetch($row['provider_id']);
                $result=InvoicePolicy::assess($row,$remote,$client->methods($row['provider_id']));
                // Timestamp the successful provider observation, not an attempted or failed poll.
                if (!empty($result['lightning'])) { $result['lightning_observed_at']=now()->timestamp; }
                if ($row['state']==='review_ready'&&$result['state']==='pending') {
                    $result=['state'=>'review','reason'=>'settlement_regressed'];
                }
                // Capture display-only wallet evidence on pending and verified settled receipts.
                // The bounded read cannot change the payment decision, including on failure.
                if (($result['state']==='pending'&&in_array($result['reason'],['confirming','late_confirming'],true))||
                    in_array($result['state'],['review_ready','test_paid'],true)) {
                    $diagnostic='disabled';
                    if (self::confirmationCounterEnabled(self::settings($gateway),$row['environment'])) {
                        try { $result['confirmation_progress']=$client->confirmationProgress($remote,$result,$diagnostic); }
                        catch (\Throwable $error) { $result['confirmation_progress']=null; $diagnostic=GreenfieldClient::diagnostic($error); }
                    }
                    $result['confirmation_diagnostic']=$diagnostic;
                }
            }
        } catch (\Throwable) {
            $result=['state'=>$row['state'],'unavailable'=>true]+(is_array($old)?$old:['reason'=>'provider_unavailable']);
        }
        // Record when Paywarr first observed a valid receipt, independently of the settlement fingerprint.
        if (!empty($old['first_received_at'])) {
            $result['first_received_at']=$old['first_received_at'];
        } elseif (!empty($result['payments'])&&empty($result['unavailable'])) {
            $result['first_received_at']=now()->timestamp;
        }
        $changes=['state'=>$result['state'],'observation_json'=>json_encode($result,JSON_THROW_ON_ERROR),
            'revision'=>DB::raw('revision+1'),'last_checked_at'=>now(),'updated_at'=>now()];
        if ($result['state']==='expired') { $changes['active_key']=null; }
        $won=DB::table(self::TABLE)->where('id',$row['id'])->where('revision',$row['revision'])->where('state',$row['state'])->update($changes)===1;
        $fresh=self::find($order)??throw new RuntimeException('Attempt disappeared');
        if (!$won||!empty($result['unavailable'])||!self::bound($fresh)||!InvoicePolicy::automatic($result)) { return $fresh; }
        $gateway=self::record((int)$fresh['gateway_id']);
        // Turned off: the payment waits for a person, or for the gateway to be turned on again.
        if (!$gateway->enabled||!self::settles(self::settings($gateway),$fresh['environment'])) { return $fresh; }
        try { self::credit($fresh,$result,null); }
        catch (\Throwable $error) {
            // Paymenter activates services after the payment is committed. If that fails the payment stands,
            // so nothing is recorded again; the fault goes to the log instead of disappearing.
            if ((self::find($order)['state']??null)==='credited') { report($error); return self::find($order); }
            DB::table(self::TABLE)->where('id',$fresh['id'])->where('revision',$fresh['revision'])->where('state','review_ready')
                ->update(['state'=>'review','observation_json'=>json_encode(['state'=>'review','reason'=>'credit_conflict']+$result,JSON_THROW_ON_ERROR),
                    'revision'=>DB::raw('revision+1'),'updated_at'=>now()]);
        }
        return self::find($order)??throw new RuntimeException('Attempt disappeared');
    }

    public static function unavailable(array $row): bool
    {
        return !empty(json_decode($row['observation_json']??'null',true)['unavailable']);
    }

    /** At most one check per attempt every $seconds, however many pages are open. */
    public static function refreshDue(string $order,int $seconds=20): void
    {
        if (DB::table(self::TABLE)->where('order_id',$order)->whereIn('state',['pending','review_ready'])
            ->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subSeconds($seconds)))
            ->update(['last_checked_at'=>now()])===1) { self::refresh($order); }
    }

    /** A signed webhook only says where to look. False asks BTCPay to deliver it again. */
    public static function notified(string $environment,string $providerId): bool
    {
        $order=DB::table(self::TABLE)->where('environment',$environment)->where('provider_id',$providerId)->value('order_id');
        return $order===null||!self::unavailable(self::refresh($order));
    }

    public static function sweep(): void
    {
        if (!Schema::hasTable(self::TABLE)) { return; }
        DB::table(self::TABLE)->whereIn('state',['new','creating'])->where('updated_at','<=',now()->subMinutes(10))
            ->update(['state'=>'failed','active_key'=>null,'updated_at'=>now()]);
        $rows=DB::table(self::TABLE)->whereNotNull('provider_id')->where(fn($q)=>$q
            ->where(fn($open)=>$open->whereIn('state',['pending','review_ready'])
                ->where(fn($due)=>$due->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subMinute())))
            // BTCPay watches an expired invoice for a while, so a late payment still turns up.
            ->orWhere(fn($late)=>$late->where('state','expired')->where('expires_at','>=',now()->subDays(3)->timestamp)
                ->where('last_checked_at','<=',now()->subMinutes(30))))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checked_at')->limit(20)->pluck('order_id');
        foreach ($rows as $order) { try { self::refresh($order); } catch (\Throwable) {} }
    }

    /** Staff approval, for a late payment or while automatic recording is off. Plain test payments never reach the ledger. */
    public static function approve(string $order,string $fingerprint,int $actor): void
    {
        $row=self::find($order)??throw new RuntimeException('Unknown attempt');
        if (!self::bound($row)||$actor<1) { throw new RuntimeException('Not a payment for an invoice'); }
        if ($row['environment']==='test'&&!self::settles(self::settings(self::record((int)$row['gateway_id'])),'test')) { throw new RuntimeException('Sandbox is off'); }
        if ($row['state']==='credited') { return; }
        $old=json_decode($row['observation_json']??'null',true);
        if ($row['state']!=='review_ready'||($old['fingerprint']??null)!==$fingerprint) { throw new RuntimeException('Review evidence changed'); }
        $row=self::refresh($order);
        if ($row['state']==='credited') { return; }
        $evidence=json_decode($row['observation_json']??'null',true);
        if ($row['state']!=='review_ready'||!empty($evidence['unavailable'])||($evidence['fingerprint']??null)!==$fingerprint) {
            throw new RuntimeException('Review evidence changed');
        }
        self::credit($row,$evidence,$actor);
    }

    /** One transaction: claim the payment, then pay the invoice its original price. */
    private static function credit(array $row,array $evidence,?int $actor): void
    {
        $references=InvoicePolicy::references($evidence);
        DB::transaction(static function()use($row,$actor,$references){
            // Consistent lock order with the reservation and Monero credit paths.
            $invoice=Invoice::query()->whereKey($row['invoice_id'])->lockForUpdate()->firstOrFail();
            if (DB::table(self::TABLE)->where('id',$row['id'])->whereNotNull('invoice_id')
                ->where('state','review_ready')->where('revision',$row['revision'])
                ->update(['state'=>'crediting','credit_reference'=>$references[0],'updated_at'=>now()])!==1) {
                throw new RuntimeException('Attempt changed');
            }
            foreach ($references as $reference) {
                DB::table('paywarr_crypto_credit_claims')->insert(['reference'=>$reference,'provider'=>$row['environment']==='test'?'btcpay_sandbox':'btcpay','order_id'=>$row['order_id'],'created_at'=>now()]);
            }
            self::record((int)$row['gateway_id']);
            if ($invoice->status!==Invoice::STATUS_PENDING||
                CheckoutPolicy::quote($invoice->currency_code,$invoice->remaining)!==['currency'=>$row['currency'],'price'=>$row['price']]) {
                throw new RuntimeException('Invoice balance changed');
            }
            $transaction='paywarr-btcpay-'.$row['order_id'];
            if (InvoiceTransaction::query()->where('transaction_id',$transaction)->exists()) { throw new RuntimeException('Existing transaction'); }
            $invoice->transactions()->create(['gateway_id'=>$row['gateway_id'],'amount'=>$row['price'],
                'status'=>InvoiceTransactionStatus::Succeeded,'transaction_id'=>$transaction,'is_credit_transaction'=>false]);
            if ($invoice->refresh()->status!==Invoice::STATUS_PAID) { throw new RuntimeException('Native credit failed'); }
            DB::table(self::TABLE)->where('id',$row['id'])->update(['state'=>'credited','approved_by'=>$actor,'updated_at'=>now()]);
        });
    }
}
