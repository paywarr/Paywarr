<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            // Unix timestamp; temporarily holds the lease expiry during verification,
            // then the next permitted check time. Existing attempts are immediately due.
            $t->unsignedBigInteger('next_check_at')->nullable()->index();
        });
    }

    public function down(): void {
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            $t->dropIndex(['next_check_at']);
            $t->dropColumn('next_check_at');
        });
    }
};
