<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            // Null means unknown, not zero. Older attempts recover on the next sweep.
            $t->unsignedTinyInteger('confirmations')->nullable();
        });
    }

    public function down(): void {
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            $t->dropColumn('confirmations');
        });
    }
};
