<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_btcpay_attempts',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('gateway_id'); $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable(); $t->string('environment',8);
            $t->string('order_id',100)->unique(); $t->string('provider_id',128)->nullable();
            $t->string('store_id',128); $t->string('server_url',512); $t->string('checkout_url',768)->nullable();
            $t->string('currency',3); $t->string('price',40); $t->string('state',24)->index();
            $t->text('pin_json')->nullable(); $t->string('address_hash',64)->nullable()->unique();
            $t->text('observation_json')->nullable(); $t->unsignedBigInteger('revision')->default(0);
            $t->string('credit_reference',64)->nullable()->unique(); $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('last_checked_at')->nullable()->index(); $t->timestamps();
            $t->unique(['gateway_id','invoice_id']); $t->unique(['gateway_id','environment','provider_id'],'pw_btcpay_provider_unique');
        });
    }
    public function down(): void {
        if (Schema::hasTable('paywarr_btcpay_attempts')&&DB::table('paywarr_btcpay_attempts')->exists()) {
            throw new \RuntimeException('Preserve BTCPay records before rollback');
        }
        Schema::dropIfExists('paywarr_btcpay_attempts');
    }
};
