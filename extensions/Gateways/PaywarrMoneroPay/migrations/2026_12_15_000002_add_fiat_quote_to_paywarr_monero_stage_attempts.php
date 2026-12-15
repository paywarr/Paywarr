<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_stage_attempts',function(Blueprint $t){
            $t->string('fiat_currency',3)->nullable();
            $t->string('fiat_price',20)->nullable();
            $t->string('fiat_rate',20)->nullable();
            $t->unsignedBigInteger('rate_at')->nullable();
        });
    }
    public function down(): void {
        if (DB::table('paywarr_monero_stage_attempts')->whereNotNull('fiat_currency')->exists()) {
            throw new \RuntimeException('Export fiat quote history before rollback');
        }
        Schema::table('paywarr_monero_stage_attempts',fn(Blueprint $t)=>$t->dropColumn(['fiat_currency','fiat_price','fiat_rate','rate_at']));
    }
};
