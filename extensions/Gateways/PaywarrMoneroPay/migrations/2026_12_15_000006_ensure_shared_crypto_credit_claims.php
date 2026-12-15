<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('paywarr_crypto_credit_claims')) { return; }
        // Never silently recreate an empty claim ledger alongside existing historical attempts.
        foreach (['paywarr_crypto_attempts','paywarr_btcpay_attempts','paywarr_monero_live_attempts'] as $table) {
            if (Schema::hasTable($table) && \Illuminate\Support\Facades\DB::table($table)->whereNotNull('credit_reference')->exists()) {
                throw new \RuntimeException('Restore the original crypto credit claim ledger before proceeding');
            }
        }
        Schema::create('paywarr_crypto_credit_claims',function(Blueprint $t){
            $t->string('reference',64)->primary();
            $t->string('provider',16);
            $t->string('order_id',128);
            $t->timestamp('created_at')->nullable();
        });
    }
    public function down(): void {
        // This is a shared append-only reservation ledger; never remove it on rollback.
    }
};
