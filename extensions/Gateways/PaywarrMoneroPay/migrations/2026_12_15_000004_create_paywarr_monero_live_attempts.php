<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_monero_live_attempts',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('invoice_id')->unique();
            $t->unsignedBigInteger('gateway_id');
            $t->string('order_id',64)->unique();
            $t->string('endpoint',512);
            $t->string('wallet_identity',64);
            $t->string('currency',3);
            $t->string('fiat_price',20);
            $t->string('fiat_rate',20);
            $t->unsignedBigInteger('rate_at');
            $t->unsignedBigInteger('atomic_amount');
            $t->string('address',95)->nullable()->unique();
            $t->string('provider_created_at',64)->nullable();
            $t->unsignedBigInteger('created_height')->nullable();
            $t->unsignedInteger('account_index')->nullable();
            $t->unsignedInteger('address_index')->nullable();
            $t->unsignedBigInteger('first_seen_at')->nullable();
            $t->string('observed_tx_hash',64)->nullable();
            $t->string('credit_reference',64)->nullable()->unique();
            $t->string('state',24)->index();
            $t->string('reason',64)->nullable();
            $t->unsignedBigInteger('revision')->default(0);
            $t->unsignedBigInteger('expires_at');
            $t->timestamp('last_checked_at')->nullable()->index();
            $t->timestamp('credited_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void {
        if (Schema::hasTable('paywarr_monero_live_attempts') && DB::table('paywarr_monero_live_attempts')->exists()) {
            throw new \RuntimeException('Export and reconcile Monero payments before rollback');
        }
        Schema::dropIfExists('paywarr_monero_live_attempts');
    }
};
