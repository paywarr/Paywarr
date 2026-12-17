<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('paywarr_crypto_attempts', function (Blueprint $table) {
            $table->text('bitcoin_pin_json')->nullable();
            $table->string('bitcoin_address_hash', 64)->nullable()->unique();
            $table->string('approval_method', 24)->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('paywarr_crypto_attempts')->whereNotNull('bitcoin_pin_json')->exists()) {
            throw new \RuntimeException('Preserve Bitcoin verification records before rollback');
        }
        Schema::table('paywarr_crypto_attempts', function (Blueprint $table) {
            $table->dropUnique(['bitcoin_address_hash']);
            $table->dropColumn(['bitcoin_pin_json', 'bitcoin_address_hash', 'approval_method']);
        });
    }
};
