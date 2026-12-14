<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('paywarr_crypto_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gateway_id');
            $table->unsignedBigInteger('invoice_id');
            $table->string('order_id', 128)->unique();
            $table->string('provider_id', 128)->nullable();
            $table->string('store_id', 128);
            $table->string('api_url', 512);
            $table->string('checkout_url', 512);
            $table->string('currency', 3);
            // Preserve the exact quote on both SQLite and MariaDB.
            $table->string('price', 40);
            $table->string('state', 24)->index();
            $table->string('credit_reference', 64)->nullable()->unique();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('observation_json')->nullable();
            $table->unsignedBigInteger('observation_version')->default(0);
            $table->timestamp('last_checked_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['gateway_id', 'invoice_id']);
            $table->unique(['gateway_id', 'provider_id']);
        });
    }

    public function down(): void
    {
        // Do not silently erase payment history when rolling back.
        if (Schema::hasTable('paywarr_crypto_attempts') &&
            \Illuminate\Support\Facades\DB::table('paywarr_crypto_attempts')->exists()) {
            throw new \RuntimeException('Export and reconcile crypto attempts before rollback');
        }
        Schema::dropIfExists('paywarr_crypto_attempts');
    }
};
