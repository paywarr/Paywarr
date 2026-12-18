<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Premium Access V2: a place per service. scope is '' for ordinary places and
 * the one-time-fee places of V1 (one live place per identity, as before) and
 * 'service:<server id>' for a place bought with a Paymenter product of that
 * service; service_id is the Paymenter service the place belongs to. One live
 * place per identity and scope. Existing rows keep scope '' and work as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paywarr_admission_seats', function (Blueprint $table) {
            if (!Schema::hasColumn('paywarr_admission_seats', 'scope')) {
                $table->string('scope', 80)->default('');
            }
            if (!Schema::hasColumn('paywarr_admission_seats', 'service_id')) {
                $table->unsignedBigInteger('service_id')->nullable()->index();
            }
        });
        Schema::table('paywarr_admission_seats', function (Blueprint $table) {
            $table->dropUnique(['live_identity']);
            $table->unique(['live_identity', 'scope']);
        });
    }

    public function down(): void
    {
        // Only possible while nobody holds places in two services at once.
        Schema::table('paywarr_admission_seats', function (Blueprint $table) {
            $table->dropUnique(['live_identity', 'scope']);
            $table->unique(['live_identity']);
            $table->dropColumn(['scope', 'service_id']);
        });
    }
};
