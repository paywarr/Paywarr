<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            // All pre-existing native invoice attempts were mainnet-only.
            $t->string('network',8)->default('mainnet')->index();
        });
    }
    public function down(): void {
        if (DB::table('paywarr_monero_live_attempts')->where('network','!=','mainnet')->exists()) {
            throw new \RuntimeException('Preserve sandbox invoice history before rollback');
        }
        Schema::table('paywarr_monero_live_attempts',function(Blueprint $t){
            $t->dropIndex(['network']);
            $t->dropColumn('network');
        });
    }
};
