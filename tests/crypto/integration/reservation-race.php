<?php
declare(strict_types=1);

// Called by btcpay.php while the same disposable BTC sandbox fixtures are active.
// Re-enter the actual competing gateway on a second PDO immediately after the
// first transaction reads the native invoice, before either gateway reserves.
use App\Models\Invoice;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LiveRuntime;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

$raceOriginal=DB::getDefaultConnection();
$raceOther='crypto_reservation_race';
$raceFirst=DB::connection($raceOriginal);
$raceDriver=$raceFirst->getDriverName();
config(['database.connections.'.$raceOther=>$raceFirst->getConfig()]);
$raceSecond=DB::connection($raceOther);
checkCrypto($raceFirst->getPdo()!==$raceSecond->getPdo(),'race requires separate PDO connections');
if ($raceDriver==='sqlite') {
    $raceSecond->getPdo()->exec('PRAGMA busy_timeout = 100');
} else {
    $raceSecond->getPdo()->exec('SET SESSION innodb_lock_wait_timeout = 1');
}

$raceGateway=$liveGateway->fresh();
$raceOldMode=$raceGateway->settings()->where('key','checkout_mode')->value('value');
$raceOldStage=getenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED');
$raceOldLive=getenv('PAYWARR_MONEROPAY_LIVE_ENABLED');
$raceGateway->settings()->where('key','checkout_mode')->update(['value'=>'sandbox']);
putenv('PAYWARR_MONEROPAY_SANDBOX_ENABLED=1');
putenv('PAYWARR_MONEROPAY_LIVE_ENABLED=0');

$raceArmed=false; $raceHit=false; $raceCompetitor=null; $raceError=null; $raceResult=null;
DB::listen(static function(QueryExecuted $query) use (
    &$raceArmed,&$raceHit,&$raceCompetitor,&$raceError,&$raceResult,$raceOriginal,$raceOther
): void {
    if (!$raceArmed || $query->connectionName!==$raceOriginal ||
        $query->connection->transactionLevel()!==1 ||
        !preg_match('/^select .*from [`"]?invoices[`"]?\s/i',$query->sql)) {
        return;
    }
    $raceArmed=false; $raceHit=true;
    DB::setDefaultConnection($raceOther);
    try {
        $raceResult=$raceCompetitor();
    } catch (\Throwable $e) {
        $raceError=$e;
    } finally {
        DB::setDefaultConnection($raceOriginal);
    }
});
$raceBlocked=static fn(?\Throwable $e): bool=>$e instanceof \PDOException &&
    preg_match('/database (?:table )?is locked|database is busy|lock wait timeout|deadlock/i',$e->getMessage())===1;

try {
    foreach (['btc','xmr'] as $raceWinnerIndex=>$raceFirstKind) {
        [$raceInvoice]=$order();
        $raceId=(int)$raceInvoice->id;
        $raceActor=(int)$raceInvoice->user_id;
        $raceAddress='7'.str_repeat($raceWinnerIndex===0?'C':'D',94);
        $racePrimary='5'.str_repeat('C',94);
        $raceCreates=0;
        $raceClient=new MoneroPayClient('https://race-sandbox.example',
            static function($method,$path,$data) use($raceAddress,&$raceCreates) {
                if ($path==='/health') return ['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]];
                checkCrypto($method==='POST'&&$path==='/receive','unexpected race provider request');
                checkCrypto(DB::connection()->transactionLevel()===0,'XMR provider called in reservation transaction');
                $raceCreates++;
                return ['address'=>$raceAddress,'amount'=>$data['amount'],'description'=>$data['description'],'created_at'=>'2026-12-15T00:00:00Z'];
            },'stagenet');
        $raceWallet=new WalletRpc('stagenet',$racePrimary,
            static fn($method,$params)=>match($method) {
                'get_height'=>['height'=>101],
                'validate_address'=>['valid'=>true,'integrated'=>false,'subaddress'=>true,'nettype'=>'stagenet'],
                'get_address_index'=>['index'=>['major'=>0,'minor'=>20+$raceWinnerIndex]],
                'get_address'=>['address'=>$racePrimary,'addresses'=>[['address'=>$raceAddress,'address_index'=>20+$raceWinnerIndex,'used'=>false]]],
                default=>throw new RuntimeException('Unexpected race wallet request'),
            },
            static fn()=>['height'=>101,'target_height'=>101,'nettype'=>'stagenet','synchronized'=>true,'offline'=>false,'status'=>'OK','untrusted'=>false],
            str_repeat('c',64));
        $raceBtc=static fn()=>Runtime::begin($bp->fresh(),'test',['currency'=>'USD','price'=>'99.00'],$raceId,$raceActor,'https://shop.example/invoice');
        $raceXmr=static fn()=>LiveRuntime::begin($raceId,$raceActor,$raceClient,$raceWallet);
        $raceStart=$raceFirstKind==='btc'?$raceBtc:$raceXmr;
        $raceCompetitor=$raceFirstKind==='btc'?$raceXmr:$raceBtc;
        $raceHit=false; $raceError=null; $raceResult=null; $raceArmed=true;
        $raceBefore=$n;
        $raceStartError=null; $raceStartResult=null;
        try {
            $raceStartResult=$raceStart();
        } catch (\Throwable $e) {
            $raceStartError=$e;
        } finally {
            $raceArmed=false;
        }
        checkCrypto($raceHit,'reservation interleaving did not execute');
        checkCrypto($raceFirst->transactionLevel()===0&&$raceSecond->transactionLevel()===0,'reservation leaked transaction');
        if ($raceStartError!==null) {
            checkCrypto($raceDriver==='sqlite'&&$raceBlocked($raceStartError)&&$raceError===null&&is_string($raceResult),
                'unexpected first reservation failure: '.$raceStartError->getMessage());
        } else {
            checkCrypto(is_string($raceStartResult)&&$raceBlocked($raceError)&&$raceResult===null,
                'competing connection did not fail on the reservation lock: '.($raceError?->getMessage()??'no error'));
        }
        $raceBtcRow=DB::table('paywarr_btcpay_attempts')->where('invoice_id',$raceId)->first();
        $raceXmrRow=LiveRuntime::find($raceId);
        checkCrypto(($raceBtcRow!==null)!==($raceXmrRow!==null),'competing gateways persisted two or zero attempts');
        checkCrypto($n-$raceBefore+$raceCreates===1,'competing gateways created two or zero provider destinations');
        if ($raceBtcRow!==null) {
            checkCrypto($raceBtcRow->state==='pending'&&$raceBtc()===$raceBtcRow->order_id,'winning BTC attempt not reusable');
            $raceRetry=$raceXmr;
        } else {
            checkCrypto($raceXmrRow['state']==='pending'&&$raceXmr()===$raceXmrRow['order_id'],'winning XMR attempt not reusable');
            $raceRetry=$raceBtc;
        }
        DB::setDefaultConnection($raceOther);
        try {
            try {
                $raceRetry();
                throw new LogicException('losing gateway allowed after reservation commit');
            } catch (RuntimeException $e) {
                checkCrypto($e->getMessage()==='Previous crypto attempt requires reconciliation','unexpected losing gateway retry: '.$e->getMessage());
            }
        } finally {
            DB::setDefaultConnection($raceOriginal);
        }
        checkCrypto($n-$raceBefore+$raceCreates===1,'retry allocated another receiving destination');
        checkCrypto(Invoice::findOrFail($raceId)->transactions()->count()===0,'reservation credited invoice without payment');
    }

    // A competing invoice edit cannot pass unnoticed between the locked read
    // and persistence. SQLite may reject either writer; MariaDB locks the row.
    [$raceInvoice]=$order();
    $raceId=(int)$raceInvoice->id;
    $raceActor=(int)$raceInvoice->user_id;
    $raceBefore=$n;
    $raceCompetitor=static fn()=>DB::table('invoices')->where('id',$raceId)->update(['status'=>'paid']);
    $raceHit=false; $raceError=null; $raceResult=null; $raceArmed=true;
    $raceStartError=null;
    try {
        Runtime::begin($bp->fresh(),'test',['currency'=>'USD','price'=>'99.00'],$raceId,$raceActor,'https://shop.example/invoice');
    } catch (\Throwable $e) {
        $raceStartError=$e;
    } finally {
        $raceArmed=false;
    }
    checkCrypto($raceHit,'invoice status interleaving did not execute');
    if ($raceStartError!==null) {
        checkCrypto($raceDriver==='sqlite'&&$raceBlocked($raceStartError)&&$raceError===null&&$raceResult===1,
            'unexpected invoice mutation race failure: '.$raceStartError->getMessage());
        checkCrypto($raceInvoice->fresh()->status==='paid'&&$n===$raceBefore&&
            DB::table('paywarr_btcpay_attempts')->where('invoice_id',$raceId)->doesntExist(),
            'changed invoice acquired a receiving destination');
        rejectsCrypto(fn()=>Runtime::begin($bp->fresh(),'test',['currency'=>'USD','price'=>'99.00'],$raceId,$raceActor,'https://shop.example/invoice'),
            'paid invoice accepted on retry');
    } else {
        checkCrypto($raceBlocked($raceError)&&$raceInvoice->fresh()->status==='pending'&&$n===$raceBefore+1,
            'invoice mutation was not serialized against reservation');
    }
    checkCrypto($raceInvoice->transactions()->count()===0,'reservation manufactured invoice credit');
} finally {
    $raceArmed=false;
    DB::setDefaultConnection($raceOriginal);
    DB::purge($raceOther);
    $raceGateway->settings()->where('key','checkout_mode')->update(['value'=>$raceOldMode]);
    putenv($raceOldStage===false?'PAYWARR_MONEROPAY_SANDBOX_ENABLED':'PAYWARR_MONEROPAY_SANDBOX_ENABLED='.$raceOldStage);
    putenv($raceOldLive===false?'PAYWARR_MONEROPAY_LIVE_ENABLED':'PAYWARR_MONEROPAY_LIVE_ENABLED='.$raceOldLive);
}
echo "CRYPTO-RESERVATION-RACE-OK\n";
