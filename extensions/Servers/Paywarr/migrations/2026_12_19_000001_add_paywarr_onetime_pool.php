<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #151: one-time access has places of its own, so selling it never uses
 * up the premium places of Product Access. Additive: existing pools, their
 * limits and every place (also earlier one-time fees in the premium pool) stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('paywarr_admission_pools')->insertOrIgnore(['pool' => 'onetime', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Places keep their rows: the customers stay admitted.
        DB::table('paywarr_admission_pools')->where('pool', 'onetime')->delete();
    }
};
