<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_monero_stage_attempts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id')->index();
            $t->string('order_id',64)->unique();
            $t->string('endpoint',512);
            $t->unsignedBigInteger('atomic_amount');
            $t->string('address',95)->nullable()->unique();
            $t->string('provider_created_at',64)->nullable();
            $t->string('state',24)->index();
            $t->unsignedBigInteger('revision')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('last_checked_at')->nullable()->index();
            $t->timestamps();
        });
    }
    public function down(): void {
        if (Schema::hasTable('paywarr_monero_stage_attempts') && DB::table('paywarr_monero_stage_attempts')->exists()) {
            throw new \RuntimeException('Export Stagenet attempts before rollback');
        }
        Schema::dropIfExists('paywarr_monero_stage_attempts');
    }
};
