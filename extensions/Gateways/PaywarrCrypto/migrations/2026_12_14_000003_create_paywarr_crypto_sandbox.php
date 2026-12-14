<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('paywarr_crypto_sandbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->index();
            $table->string('reference', 40)->unique();
            $table->string('price', 40);
            $table->string('currency', 3);
            $table->string('state', 24);
            $table->string('scenario', 32)->nullable();
            $table->string('assessment', 24);
            $table->string('reason', 64);
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paywarr_crypto_sandbox');
    }
};
