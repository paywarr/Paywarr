<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class LiveRuntime
{
    private const TABLE='paywarr_monero_live_attempts';
    private const ACTIVE=['pending','confirming','wallet_pending','expired'];
    private const CHECK_INTERVAL=30;
    private const EXPIRED_INTERVAL=300;
    private const CHECK_LEASE=300;

    public static function record(): Gateway
    {
        $rows=Gateway::query()->where('extension','PaywarrMoneroPay')->limit(2)->get();
        if ($rows->count()!==1) { throw new RuntimeException('Monero gateway missing or ambiguous'); }
        return $rows->first();
    }

    public static function enabled(Gateway $gateway,string $network='mainnet'): bool
    {
        return self::network($gateway)===$network;
    }

    public static function network(Gateway $gateway): ?string
    {
        return $gateway->enabled ? LivePolicy::network(ExtensionHelper::settingsToArray($gateway->settings)) : null;
    }

    /** Sandbox uses a deliberately fictional, fixed rate; never a mainnet quote. */
    public static function networkQuote(string $network,string $currency,string $price): array
    {
        if ($network==='mainnet') { return MarketRates::quote($currency,$price); }
        if ($network!=='stagenet') { throw new RuntimeException('Invalid payment network'); }
        $now=now()->timestamp;
        return FiatQuote::fromFeed($currency,$price,['monero'=>['dkk'=>1000,'eur'=>1000,'usd'=>1000,'last_updated_at'=>$now]],$now);
    }

    public static function find(int $invoice): ?array
    {
        $row=DB::table(self::TABLE)->where('invoice_id',$invoice)->first();
        return $row?(array)$row:null;
    }

    private static function assertContext(MoneroPayClient $client,WalletRpc $wallet): Gateway
    {
        $gateway=self::record();
        if (!self::enabled($gateway,$client->network)||$wallet->network!==$client->network||
            !preg_match('/\A[a-f0-9]{64}\z/',$wallet->identity)) {
            throw new RuntimeException('Verified checkout disabled or network mismatch');
        }
        return $gateway;
    }

    private static function quote(Invoice $invoice): array
    {
        $quote=InvoiceQuote::quote($invoice->currency_code,$invoice->remaining);
        if (!in_array($quote['currency'],FiatQuote::CURRENCIES,true)) { throw new RuntimeException('Unsupported invoice currency'); }
        return $quote;
    }

    private static function original(array $row,Gateway $gateway,MoneroPayClient $client,WalletRpc $wallet): bool
    {
        return $row['network']===$client->network && (int)$row['gateway_id']===(int)$gateway->id && $row['endpoint']===$client->url &&
            hash_equals($row['wallet_identity'],$wallet->identity);
    }

    private static function unchanged(Invoice $invoice,array $row): bool
    {
        return $invoice->status===Invoice::STATUS_PENDING &&
            self::quote($invoice)===['currency'=>$row['currency'],'price'=>$row['fiat_price']];
    }

    /** Create at most one attempt per native invoice; never repeat an ambiguous POST. */
    public static function begin(int $invoiceId,int $actor,MoneroPayClient $client,WalletRpc $wallet): string
    {
        $gateway=self::assertContext($client,$wallet);
        $invoice=Invoice::query()->whereKey($invoiceId)->where('user_id',$actor)->firstOrFail();
        $existing=self::find($invoiceId);
        if ($existing!==null) {
            if (!self::original($existing,$gateway,$client,$wallet)||!self::unchanged($invoice,$existing)) {
                throw new RuntimeException('Original payment context changed');
            }
            return $existing['order_id'];
        }
        if ($invoice->status!==Invoice::STATUS_PENDING) { throw new RuntimeException('Invoice unavailable'); }
        $fiat=self::quote($invoice);
        $quote=self::networkQuote($client->network,$fiat['currency'],$fiat['price']);
        if (!$client->healthy()) { throw new RuntimeException('MoneroPay unavailable'); }
        $height=$wallet->height();
        $order='pw-xmr-'.($client->network==='stagenet'?'stage':'live').'-'.bin2hex(random_bytes(16));
        DB::transaction(static function()use($invoiceId,$actor,$gateway,$client,$wallet,$quote,$height,$order,$fiat) {
            $fresh=Invoice::query()->whereKey($invoiceId)->where('user_id',$actor)->lockForUpdate()->firstOrFail();
            if ($fresh->status!==Invoice::STATUS_PENDING||self::quote($fresh)!==$fiat||$quote['expires_at']<=now()->timestamp||
                !self::enabled(self::record(),$client->network)) { throw new RuntimeException('Invoice or gateway changed'); }
            foreach (['paywarr_crypto_attempts','paywarr_btcpay_attempts'] as $legacy) {
                if (Schema::hasTable($legacy)&&DB::table($legacy)->where('invoice_id',$invoiceId)->exists()) {
                    throw new RuntimeException('Previous crypto attempt requires reconciliation');
                }
            }
            DB::table(self::TABLE)->insert([
                'invoice_id'=>$invoiceId,'gateway_id'=>$gateway->id,'order_id'=>$order,'network'=>$client->network,
                'endpoint'=>$client->url,'wallet_identity'=>$wallet->identity,'created_height'=>$height,
                'currency'=>$quote['currency'],'fiat_price'=>$quote['fiat_price'],'fiat_rate'=>$quote['rate'],
                'rate_at'=>$quote['rate_at'],'atomic_amount'=>$quote['atomic_amount'],'expires_at'=>$quote['expires_at'],
                'state'=>'creating','created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        try {
            $remote=$client->create($quote['atomic_amount'],$order);
            $pin=$wallet->pin($remote['address'],$height);
            // Wallet ownership must be proven before the address is ever displayed to a customer.
            if (DB::table(self::TABLE)->where('order_id',$order)->where('state','creating')->update([
                'address'=>$pin['address'],'account_index'=>$pin['account_index'],'address_index'=>$pin['address_index'],
                'provider_created_at'=>$remote['created_at'],'state'=>'pending','revision'=>1,'updated_at'=>now(),
            ])!==1) { throw new RuntimeException('Attempt binding changed'); }
            return $order;
        } catch (\Throwable) {
            DB::table(self::TABLE)->where('order_id',$order)->where('state','creating')->update([
                'state'=>'review','reason'=>'creation_uncertain','updated_at'=>now(),
            ]);
            throw new RuntimeException('Payment creation uncertain; contact support');
        }
    }

    private static function update(array $row,string $state,?string $reason,?int $seen,?string $hash,?int $confirmations=null): bool
    {
        return DB::table(self::TABLE)->where('id',$row['id'])->where('revision',$row['revision'])
            ->where('state',$row['state'])->update([
                'state'=>$state,'reason'=>$reason,'first_seen_at'=>$seen,'observed_tx_hash'=>$hash,'confirmations'=>$confirmations,
                'revision'=>DB::raw('revision+1'),'last_checked_at'=>now(),'updated_at'=>now(),
            ])===1;
    }

    /** No credit based on a browser or callback. Fresh provider and wallet observations are mandatory. */
    public static function refresh(int $invoiceId,MoneroPayClient $client,WalletRpc $wallet): void
    {
        $gateway=self::assertContext($client,$wallet);
        $row=self::find($invoiceId);
        if (!$row||!in_array($row['state'],['pending','confirming','expired','wallet_pending'],true)) { return; }
        if ($row['network']!==$client->network) { throw new RuntimeException('Original payment network differs'); }
        $seen=$row['first_seen_at']===null?null:(int)$row['first_seen_at']; $hash=$row['observed_tx_hash'];
        if (!self::original($row,$gateway,$client,$wallet)||!$row['address']) {
            self::update($row,'review','configuration_changed',$seen,$hash); return;
        }
        try {
            $amount=(int)$row['atomic_amount'];
            $receipt=$client->receipt($row['address'],$row['order_id'],$amount,$row['provider_created_at']);
            $now=now()->timestamp;
            $candidate=StageStatus::classify($amount,$receipt);
            $confirmations=null;
            $state=StageStatus::classify($amount,$receipt,$now>=(int)$row['expires_at']);
            if (in_array($candidate,['confirming','test_paid'],true)) {
                $tx=$receipt['transactions'][0]['tx_hash'];
                if (!DeadlinePolicy::canFinish((int)$row['expires_at'],$now,$seen,$hash,$tx)) {
                    self::update($row,'review','late_or_changed_transfer',$seen,$hash); return;
                }
                $seen??=$now; $hash??=$tx;
                $confirmations=min(10,$receipt['transactions'][0]['confirmations']);
                $state=$candidate==='test_paid'?'wallet_pending':'confirming';
            } elseif ($hash!==null&&in_array($state,['pending','expired'],true)) {
                $state='review';
            }
            $reason=$state==='review'?'payment_exception':null;
            if ($state==='wallet_pending') {
                $pin=['address'=>$row['address'],'atomic_amount'=>$amount,'created_height'=>(int)$row['created_height'],
                    'account_index'=>(int)$row['account_index'],'address_index'=>(int)$row['address_index']];
                if ($wallet->verify($pin,$receipt)) {
                    try { self::credit($row,$gateway,$seen,$hash); }
                    catch (\Throwable) { self::update($row,'review','native_credit_conflict',$seen,$hash); }
                    return;
                }
                $reason='independent_wallet_unverified';
            }
            self::update($row,$state,$reason,$seen,$hash,$confirmations);
        } catch (\Throwable) {
            // Preserve a recoverable attempt, never credit on unavailable or ambiguous evidence.
            self::update($row,$row['state'],'verification_unavailable',$seen,$hash);
        }
    }

    private static function credit(array $row,Gateway $gateway,int $seen,string $tx): void
    {
        $ref=hash('sha256',$tx);
        DB::transaction(static function()use($row,$gateway,$seen,$tx,$ref) {
            $invoice=Invoice::query()->whereKey($row['invoice_id'])->lockForUpdate()->firstOrFail();
            $freshGateway=self::record();
            if (!self::enabled($freshGateway,$row['network'])||(int)$freshGateway->id!==(int)$gateway->id||!self::unchanged($invoice,$row)) {
                throw new RuntimeException('Invoice or gateway changed; manual accounting required');
            }
            if (!self::update($row,'crediting',null,$seen,$tx,10)) { throw new RuntimeException('Attempt changed'); }
            DB::table('paywarr_crypto_credit_claims')->insert([
                'reference'=>$ref,'provider'=>$row['network']==='stagenet'?'monero_sandbox':'moneropay','order_id'=>$row['order_id'],'created_at'=>now(),
            ]);
            $transaction='paywarr-moneropay-'.$row['order_id'];
            if (InvoiceTransaction::query()->where('transaction_id',$transaction)->exists()) {
                throw new RuntimeException('Existing transaction requires reconciliation');
            }
            $invoice->transactions()->create(['gateway_id'=>$gateway->id,'amount'=>$row['fiat_price'],
                'status'=>InvoiceTransactionStatus::Succeeded,'transaction_id'=>$transaction,'is_credit_transaction'=>false]);
            if ($invoice->refresh()->status!==Invoice::STATUS_PAID) { throw new RuntimeException('Native credit failed'); }
            DB::table(self::TABLE)->where('id',$row['id'])->where('state','crediting')->update([
                'state'=>'credited','credit_reference'=>$ref,'credited_at'=>now(),'updated_at'=>now(),
            ]);
        });
    }

    /** Shared gate for customer refresh and the scheduler. No DB transaction spans external RPC. */
    public static function refreshDue(int $invoiceId,?MoneroPayClient $client=null,?WalletRpc $wallet=null): bool
    {
        $now=now()->timestamp;
        $lease=$now+self::CHECK_LEASE;
        // Atomic claim also protects against multiple workers and processes.
        if (DB::table(self::TABLE)->where('invoice_id',$invoiceId)->whereIn('state',self::ACTIVE)
            ->whereIn('invoice_id',Invoice::query()->select('id'))
            ->where(fn($q)=>$q->whereNull('next_check_at')->orWhere('next_check_at','<=',$now))
            ->update(['next_check_at'=>$lease])!==1) { return false; }
        try {
            $row=self::find($invoiceId);
            if ($row===null) { return false; }
            $network=$row['network'];
            try {
                self::refresh($invoiceId,$client??MoneroPayClient::configured($network),$wallet??WalletRpc::configured($network));
            } catch (\Throwable) {
                // A failed configuration or connection must not keep stale payment instructions active.
                self::update($row,$row['state'],'verification_unavailable',
                    $row['first_seen_at']===null?null:(int)$row['first_seen_at'],$row['observed_tx_hash']);
            }
            return true;
        } finally {
            $current=self::find($invoiceId);
            $interval=($current['state']??null)==='expired'?self::EXPIRED_INTERVAL:self::CHECK_INTERVAL;
            DB::table(self::TABLE)->where('invoice_id',$invoiceId)->where('next_check_at',$lease)
                ->update(['next_check_at'=>now()->timestamp+$interval]);
        }
    }

    public static function sweep(): void
    {
        if (!Schema::hasTable(self::TABLE)||(!LivePolicy::deploymentEnabled()&&!LivePolicy::sandboxDeploymentEnabled())) { return; }
        $network=self::network(self::record());
        if ($network===null) { return; }
        $client=MoneroPayClient::configured($network); $wallet=WalletRpc::configured($network);
        self::assertContext($client,$wallet);
        DB::table(self::TABLE)->where('network',$network)->where('state','creating')->where('updated_at','<=',now()->subMinutes(10))
            ->update(['state'=>'review','reason'=>'creation_interrupted','updated_at'=>now()]);
        $rows=DB::table(self::TABLE)->where('network',$network)->whereIn('state',self::ACTIVE)->whereIn('invoice_id',Invoice::query()->select('id'))
            ->where(fn($q)=>$q->whereNull('next_check_at')->orWhere('next_check_at','<=',now()->timestamp))
            ->orderByRaw("CASE WHEN state = 'expired' THEN 1 ELSE 0 END")
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checked_at')->limit(10)->get();
        foreach ($rows as $row) {
            try { self::refreshDue((int)$row->invoice_id,$client,$wallet); } catch (\Throwable) {}
        }
    }
}
