<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review of #153: optimistic versions for staff actions on one exact seat, a
 * terminal resolution for payment attempts (never settled or reviewed twice),
 * and a marker for transactions entered by staff instead of a gateway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paywarr_admission_seats', function (Blueprint $table) {
            if (!Schema::hasColumn('paywarr_admission_seats', 'version')) {
                $table->unsignedInteger('version')->default(1);
            }
            if (!Schema::hasColumn('paywarr_admission_seats', 'resolved_at')) {
                // Set when a payment attempt is closed for good: its money was used for a grant, refunded or written off.
                $table->unsignedBigInteger('resolved_at')->nullable();
            }
            if (!Schema::hasColumn('paywarr_admission_seats', 'manual_at')) {
                // Set when staff entered or edited a transaction on the attempt's invoice: never proof of payment.
                $table->unsignedBigInteger('manual_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('paywarr_admission_seats', function (Blueprint $table) {
            $table->dropColumn(['version', 'resolved_at', 'manual_at']);
        });
    }
};
