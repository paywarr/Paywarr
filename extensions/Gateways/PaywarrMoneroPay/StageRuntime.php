<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Isolated Stagenet records; no Invoice, service or ledger dependencies. */
final class StageRuntime
{
    private const TABLE='paywarr_monero_stage_attempts';

    public static function begin(int $actor,string $xmr,MoneroPayClient $client,?WalletRpc $wallet=null): string
    {
        return self::createAttempt($actor,AtomicAmount::parse($xmr),$client,[],now()->timestamp+3600,$wallet);
    }

    public static function beginFiat(int $actor,string $currency,string $price,MoneroPayClient $client,?WalletRpc $wallet=null): string
    {
        $quote=MarketRates::quote($currency,$price);
        return self::createAttempt($actor,$quote['atomic_amount'],$client,[
            'fiat_currency'=>$quote['currency'],'fiat_price'=>$quote['fiat_price'],
            'fiat_rate'=>$quote['rate'],'rate_at'=>$quote['rate_at'],
        ],$quote['expires_at'],$wallet);
    }

    private static function createAttempt(int $actor,int $amount,MoneroPayClient $client,array $snapshot,int $expires,?WalletRpc $wallet): string
    {
        if ($actor<1 || $expires<=now()->timestamp) { throw new RuntimeException('Invalid operator or expired quote'); }
        if ($client->network!=='stagenet'||($wallet!==null&&($wallet->network!=='stagenet'||$wallet->identity===''))) {
            throw new RuntimeException('Stagenet network required');
        }
        $height=$wallet?->height();
        if ($wallet) { $snapshot+=['wallet_identity'=>$wallet->identity,'created_height'=>$height]; }
        if (!$client->healthy()) { throw new RuntimeException('Provider unavailable'); }
        $order='pw-xmr-stage-'.bin2hex(random_bytes(16));
        DB::table(self::TABLE)->insert([
            'actor_id'=>$actor,'order_id'=>$order,'endpoint'=>$client->url,
            'atomic_amount'=>$amount,'state'=>'creating','expires_at'=>\Illuminate\Support\Carbon::createFromTimestamp($expires,config('app.timezone')),
            'created_at'=>now(),'updated_at'=>now(),
        ]+$snapshot);
        try {
            $remote=$client->create($amount,$order);
            $pin=$wallet?->pin($remote['address'],$height);
            if (DB::table(self::TABLE)->where('order_id',$order)->where('state','creating')->update([
                'address'=>$remote['address'],'provider_created_at'=>$remote['created_at'],
                'account_index'=>$pin['account_index']??null,'address_index'=>$pin['address_index']??null,
                'state'=>'pending','revision'=>1,'updated_at'=>now(),
            ])!==1) { throw new RuntimeException('Binding changed'); }
            return $order;
        } catch (\Throwable) {
            DB::table(self::TABLE)->where('order_id',$order)->where('state','creating')
                ->update(['state'=>'review','updated_at'=>now()]);
            throw new RuntimeException('Creation uncertain; inspect test history');
        }
    }

    public static function find(int $actor,string $order): ?array
    {
        $row=DB::table(self::TABLE)->where('actor_id',$actor)->where('order_id',$order)->first();
        return $row?(array)$row:null;
    }

    public static function history(int $actor): array
    {
        return DB::table(self::TABLE)->where('actor_id',$actor)->orderByDesc('id')->limit(50)
            ->get()->map(static fn($r)=>(array)$r)->all();
    }

    /** Filtered, actor-scoped history without wallet addresses or provider metadata. */
    public static function historyPage(int $actor,array $filters,int $page=1): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query=DB::table(self::TABLE)->where('actor_id',$actor)->orderByDesc('id');
        if (!empty($filters['state'])) { $query->where('state',$filters['state']); }
        if (!empty($filters['reference'])) { $query->where('order_id',$filters['reference']); }
        return $query->paginate(50,['id','order_id','atomic_amount','state','created_at'],'page',$page);
    }

    public static function refresh(int $actor,string $order,MoneroPayClient $client,?WalletRpc $wallet=null): array
    {
        $row=self::find($actor,$order)??throw new RuntimeException('Unknown test attempt');
        if (!$row['address'] || $row['state']==='creating') { return $row; }
        if ($client->network!=='stagenet'||$row['endpoint']!==$client->url||($row['wallet_identity']!==null&&
            (!$wallet||$wallet->network!=='stagenet'||$wallet->identity!==$row['wallet_identity']))) { throw new RuntimeException('Original endpoint changed'); }
        $receipt=$client->receipt($row['address'],$row['order_id'],(int)$row['atomic_amount'],$row['provider_created_at']);
        $now=now()->timestamp;
        $expiry=strtotime((string)$row['expires_at']);
        $state=StageStatus::classify((int)$row['atomic_amount'],$receipt,$expiry<=$now);
        $candidate=StageStatus::classify((int)$row['atomic_amount'],$receipt);
        $firstSeen=$row['first_seen_at']===null?null:(int)$row['first_seen_at'];
        $pinned=$row['observed_tx_hash'];
        if (in_array($candidate,['confirming','test_paid'],true)) {
            $tx=$receipt['transactions'][0]['tx_hash'];
            if (DeadlinePolicy::canFinish($expiry,$now,$firstSeen,$pinned,$tx)) {
                $state=$candidate;
                $firstSeen??=$now;
                $pinned??=$tx;
            } else { $state='review'; }
        }
        $verified=false;
        if ($state==='test_paid'&&$row['wallet_identity']!==null) {
            $verified=$wallet!==null&&$wallet->verify([
                'address'=>$row['address'],'atomic_amount'=>(int)$row['atomic_amount'],'created_height'=>(int)$row['created_height'],
                'account_index'=>(int)$row['account_index'],'address_index'=>(int)$row['address_index'],
            ],$receipt);
            if (!$verified) { $state='confirming'; }
        }
        // Review is sticky. A confirmed receipt or observed transfer that disappears is flagged.
        if ($row['state']==='review' || ($row['state']==='test_paid' && $state!=='test_paid') ||
            ($pinned!==null && in_array($state,['pending','expired'],true))) { $state='review'; }
        DB::table(self::TABLE)->where('id',$row['id'])->where('revision',$row['revision'])
            ->update(['state'=>$state,'wallet_verified'=>$verified&&$state==='test_paid','first_seen_at'=>$firstSeen,'observed_tx_hash'=>$pinned,
                'revision'=>DB::raw('revision+1'),'last_checked_at'=>now(),'updated_at'=>now()]);
        return self::find($actor,$order)??throw new RuntimeException('Test attempt disappeared');
    }

    public static function sweep(MoneroPayClient $client,?WalletRpc $wallet=null): void
    {
        if (!Schema::hasTable(self::TABLE)) { return; }
        DB::table(self::TABLE)->where('state','creating')->where('updated_at','<=',now()->subMinutes(10))
            ->update(['state'=>'review','updated_at'=>now()]);
        $rows=DB::table(self::TABLE)->where('endpoint',$client->url)->whereNotNull('address')
            ->whereIn('state',['pending','confirming','expired','test_paid'])
            ->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subMinutes(5)))
            ->where('created_at','>=',now()->subDays(7))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checked_at')->limit(20)->get();
        foreach ($rows as $row) {
            try { self::refresh((int)$row->actor_id,$row->order_id,$client,$wallet); } catch (\Throwable) {}
        }
    }
}
