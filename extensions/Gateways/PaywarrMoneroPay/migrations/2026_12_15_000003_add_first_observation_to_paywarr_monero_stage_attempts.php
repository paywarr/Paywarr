<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_stage_attempts',function(Blueprint $t){
            $t->unsignedBigInteger('first_seen_at')->nullable();
            $t->string('observed_tx_hash',64)->nullable();
        });
    }
    public function down(): void {
        if (DB::table('paywarr_monero_stage_attempts')->whereNotNull('observed_tx_hash')->exists()) {
            throw new \RuntimeException('Export test observation history before rollback');
        }
        Schema::table('paywarr_monero_stage_attempts',fn(Blueprint $t)=>$t->dropColumn(['first_seen_at','observed_tx_hash']));
    }
};
