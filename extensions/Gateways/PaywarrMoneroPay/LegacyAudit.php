<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Models\Gateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LegacyAudit
{
    /** Read-only preflight; never drop attempts, credentials, invoice or claim records. */
    public static function report(): array
    {
        $report=[];
        foreach (['PaywarrCrypto'=>'paywarr_crypto_attempts','PaywarrBTCPay'=>'paywarr_btcpay_attempts'] as $name=>$table) {
            $gateways=Gateway::query()->where('extension',$name)->pluck('id');
            $rows=Schema::hasTable($table)?DB::table($table):null;
            $attempts=$rows?(clone $rows)->count():0;
            $open=$rows?(clone $rows)->whereNotIn('state',['credited','test_paid'])->count():0;
            $transactions=DB::table('invoice_transactions')->whereIn('gateway_id',$gateways)->count();
            $report[]=['gateway'=>$name,'configured'=>$gateways->count(),'attempts'=>$attempts,'unresolved'=>$open,
                'invoice_transactions'=>$transactions,'empty'=>$gateways->isEmpty()&&$attempts===0&&$transactions===0];
        }
        return $report;
    }
}
