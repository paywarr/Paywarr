<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_monero_config',function(Blueprint $t){
            $t->string('network',16)->primary();
            $t->text('payload');
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
        });
    }
    public function down(): void {
        if (DB::table('paywarr_monero_config')->exists()) {
            throw new \RuntimeException('Export encrypted Monero configuration before rollback');
        }
        Schema::dropIfExists('paywarr_monero_config');
    }
};
