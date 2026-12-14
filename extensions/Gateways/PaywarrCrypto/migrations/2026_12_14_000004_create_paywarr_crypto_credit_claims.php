<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_crypto_credit_claims',function(Blueprint $t){
            $t->string('reference',64)->primary();
            $t->string('provider',16);
            $t->string('order_id',128);
            $t->timestamp('created_at')->nullable();
        });
        // Existing Bitcart credit references must remain reserved after upgrade.
        DB::table('paywarr_crypto_attempts')->whereNotNull('credit_reference')->orderBy('id')->chunkById(100,function($rows){
            foreach ($rows as $row) {
                DB::table('paywarr_crypto_credit_claims')->insert(['reference'=>$row->credit_reference,
                    'provider'=>'bitcart','order_id'=>$row->order_id,'created_at'=>$row->approved_at??$row->updated_at]);
            }
        });
    }
    public function down(): void {
        if (Schema::hasTable('paywarr_crypto_credit_claims')&&DB::table('paywarr_crypto_credit_claims')->exists()) {
            throw new \RuntimeException('Preserve transaction claims before rollback');
        }
        Schema::dropIfExists('paywarr_crypto_credit_claims');
    }
};
