<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_btcpay_attempts',function(Blueprint $t){
            // One open checkout per invoice. Released on expiry, so the customer can start a new one.
            $t->string('active_key',64)->nullable()->unique();
            $t->unsignedBigInteger('expires_at')->nullable();
            $t->index('invoice_id','pw_btcpay_invoice_index');
            $t->dropUnique(['gateway_id','invoice_id']);
        });
        foreach (DB::table('paywarr_btcpay_attempts')->where('environment','live')->whereNotNull('invoice_id')
            ->get(['id','gateway_id','invoice_id']) as $row) {
            DB::table('paywarr_btcpay_attempts')->where('id',$row->id)
                ->update(['active_key'=>'live:'.$row->gateway_id.':'.$row->invoice_id]);
        }
    }
    public function down(): void {
        if (DB::table('paywarr_btcpay_attempts')->exists()) {
            throw new \RuntimeException('Preserve BTCPay records before rollback');
        }
        Schema::table('paywarr_btcpay_attempts',function(Blueprint $t){
            $t->unique(['gateway_id','invoice_id']);
            $t->dropIndex('pw_btcpay_invoice_index');
            $t->dropUnique(['active_key']);
            $t->dropColumn(['active_key','expires_at']);
        });
    }
};
