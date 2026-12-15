<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_stage_attempts',function(Blueprint $t){
            $t->string('wallet_identity',64)->nullable();
            $t->unsignedBigInteger('created_height')->nullable();
            $t->unsignedInteger('account_index')->nullable();
            $t->unsignedInteger('address_index')->nullable();
            $t->boolean('wallet_verified')->default(false);
        });
    }
    public function down(): void {
        if (DB::table('paywarr_monero_stage_attempts')->whereNotNull('wallet_identity')->exists()) {
            throw new \RuntimeException('Export test wallet evidence before rollback');
        }
        Schema::table('paywarr_monero_stage_attempts',fn(Blueprint $t)=>$t->dropColumn(['wallet_identity','created_height','account_index','address_index','wallet_verified']));
    }
};
