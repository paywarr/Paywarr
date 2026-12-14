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
        $values=ExtensionHelper::settingsToArray($gateway->settings);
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

    public static function begin(Gateway $gateway,string $environment,array $quote,?int $invoiceId,?int $actorId,string $return): string
    {
        if (($environment==='live'&&($invoiceId===null||$invoiceId<1||$actorId!==null))||
            ($environment==='test'&&($invoiceId!==null||$actorId===null||$actorId<1))||
            !in_array($environment,['live','test'],true)) { throw new RuntimeException('Invalid checkout context'); }
        if ($environment==='live'&&(!$gateway->enabled||
            (ExtensionHelper::settingsToArray($gateway->settings)['checkout_mode']??null)!=='manual_review')) {
            throw new RuntimeException('Live checkout disabled');
        }
        $quote=CheckoutPolicy::quote($quote['currency'],$quote['price']);
        $client=self::client($gateway,$environment);
        $order='pwbtc-'.$environment.'-'.bin2hex(random_bytes(24));
        $snapshot=$quote+['gateway_id'=>$gateway->id,'environment'=>$environment,'invoice_id'=>$invoiceId,
            'actor_id'=>$actorId,'store_id'=>$client->storeId,'server_url'=>$client->url];
        DB::table(self::TABLE)->insertOrIgnore($snapshot+['order_id'=>$order,'state'=>'new','created_at'=>now(),'updated_at'=>now()]);
        $row=$environment==='live'?DB::table(self::TABLE)->where('gateway_id',$gateway->id)->where('invoice_id',$invoiceId)->first():
            DB::table(self::TABLE)->where('order_id',$order)->first();
        if (!$row) { throw new RuntimeException('Cannot persist checkout'); }
        foreach ($snapshot as $k=>$v) {
            if ((string)$row->$k!==(string)$v) { throw new RuntimeException('Original quote or configuration changed'); }
        }
        if ($row->state==='pending'&&$row->checkout_url) { return $client->checkout($row->checkout_url); }
        if (DB::table(self::TABLE)->where('id',$row->id)->where('state','new')
            ->update(['state'=>'creating','updated_at'=>now()])!==1) { throw new RuntimeException('Attempt requires review'); }
        try {
            $remote=$client->create((array)$row,$return);
            $pin=InvoicePolicy::pin($client->methods($remote['id']),$environment);
            $updated=DB::table(self::TABLE)->where('id',$row->id)->where('state','creating')->update([
                'provider_id'=>$remote['id'],'checkout_url'=>$remote['checkoutLink'],
                'pin_json'=>json_encode($pin,JSON_THROW_ON_ERROR),'address_hash'=>hash('sha256',$pin['address']),
                'state'=>'pending','updated_at'=>now()]);
            if ($updated!==1) { throw new RuntimeException('Checkout binding changed'); }
            return $client->checkout($remote['checkoutLink']);
        } catch (\Throwable) {
            DB::table(self::TABLE)->where('id',$row->id)->where('state','creating')->update(['state'=>'review','updated_at'=>now()]);
            throw new RuntimeException('Checkout uncertain; do not retry blindly');
        }
    }

    public static function find(string $order): ?array
    {
        $r=DB::table(self::TABLE)->where('order_id',$order)->first();
        return $r?(array)$r:null;
    }

    public static function history(?int $actorId=null): array
    {
        return DB::table(self::TABLE)->where(function ($q) use ($actorId) {
            $q->where('environment','live');
            if ($actorId!==null) { $q->orWhere(fn($test)=>$test->where('environment','test')->where('actor_id',$actorId)); }
        })->orderByDesc('id')->limit(100)->get()->map(static fn($r)=>(array)$r)->all();
    }

    public static function refresh(string $order): array
    {
        $row=self::find($order)??throw new RuntimeException('Unknown attempt');
        if (!in_array($row['state'],['pending','review_ready'],true)||!$row['provider_id']) { return $row; }
        try {
            $client=self::client(self::record((int)$row['gateway_id']),$row['environment']);
            if ($client->url!==$row['server_url']||$client->storeId!==$row['store_id']) {
                $result=['state'=>'review','reason'=>'configuration_changed'];
            } else {
                $remote=$client->fetch($row['provider_id']);
                $methods=($remote['status']??null)==='Settled'?$client->methods($row['provider_id']):[];
                $result=InvoicePolicy::assess($row,$remote,$methods);
                if ($row['state']==='review_ready'&&$result['state']==='pending') {
                    $result=['state'=>'review','reason'=>'settlement_regressed'];
                }
            }
        } catch (\Throwable) {
            $result=['state'=>$row['state'],'reason'=>'provider_unavailable'];
        }
        DB::table(self::TABLE)->where('id',$row['id'])->where('revision',$row['revision'])->where('state',$row['state'])
            ->update(['state'=>$result['state'],'observation_json'=>json_encode($result,JSON_THROW_ON_ERROR),
                'revision'=>DB::raw('revision+1'),'last_checked_at'=>now(),'updated_at'=>now()]);
        return self::find($order)??throw new RuntimeException('Attempt disappeared');
    }

    public static function sweep(): void
    {
        if (!Schema::hasTable(self::TABLE)) { return; }
        DB::table(self::TABLE)->where('state','creating')->where('updated_at','<=',now()->subMinutes(10))
            ->update(['state'=>'review','updated_at'=>now()]);
        $rows=DB::table(self::TABLE)->whereIn('state',['pending','review_ready'])->whereNotNull('provider_id')
            ->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subMinutes(5)))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checked_at')->limit(20)->get();
        foreach ($rows as $row) { try { self::refresh($row->order_id); } catch (\Throwable) {} }
    }

    /** Explicit staff approval only. Test attempts cannot reach the native ledger. */
    public static function approve(string $order,string $fingerprint,int $actor): void
    {
        $row=self::find($order)??throw new RuntimeException('Unknown attempt');
        if ($row['environment']!=='live'||!$row['invoice_id']||$actor<1) { throw new RuntimeException('Not a live payment'); }
        if ($row['state']==='credited') { return; }
        $old=json_decode($row['observation_json']??'null',true);
        if ($row['state']!=='review_ready'||($old['fingerprint']??null)!==$fingerprint) { throw new RuntimeException('Review evidence changed'); }
        $row=self::refresh($order);
        $evidence=json_decode($row['observation_json']??'null',true);
        if ($row['state']!=='review_ready'||($evidence['fingerprint']??null)!==$fingerprint||
            !preg_match('/\A([a-fA-F0-9]{64}):[0-9]+\z/',$evidence['payment_id']??'',$match)) {
            throw new RuntimeException('Verified transaction outpoint required');
        }
        $reference=hash('sha256',strtolower($match[1]));
        DB::transaction(static function()use($row,$actor,$reference){
            if (DB::table(self::TABLE)->where('id',$row['id'])->where('environment','live')
                ->where('state','review_ready')->where('revision',$row['revision'])
                ->update(['state'=>'crediting','credit_reference'=>$reference,'updated_at'=>now()])!==1) {
                throw new RuntimeException('Attempt changed');
            }
            if (Schema::hasTable('paywarr_crypto_attempts')&&DB::table('paywarr_crypto_attempts')->where('credit_reference',$reference)->exists()) {
                throw new RuntimeException('Transaction already recorded by Bitcart');
            }
            $invoice=Invoice::query()->whereKey($row['invoice_id'])->lockForUpdate()->firstOrFail();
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
