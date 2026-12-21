<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('paywarr_btcpay_diagnostics',function(Blueprint $t){
            $t->unsignedBigInteger('gateway_id');
            $t->string('environment',8);
            $t->string('kind',16);
            $t->string('fingerprint',64);
            $t->text('result');
            $t->string('checked_at',40);
            $t->primary(['gateway_id','environment','kind']);
        });
    }
    public function down(): void { Schema::dropIfExists('paywarr_btcpay_diagnostics'); }
};
