<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The Christmas calendar's ledger (Ledger.php). Ledger::switchOn() runs it, not the image: only shops that use limits get the tables. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paywarr_calendar_years', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
        });
        Schema::create('paywarr_calendar_openings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('door');
            $table->string('type', 16);
            $table->unsignedInteger('amount');
            $table->string('rarity', 16);
            // In hundredths of a free day (Rewards::estimate).
            $table->unsignedInteger('value');
            $table->string('why', 16)->nullable();
            $table->text('data');
            $table->unsignedBigInteger('opened_at');
            $table->unique(['user_id', 'year', 'door'], 'pw_calendar_once');
            $table->index(['year', 'type', 'amount'], 'pw_calendar_gift');
        });
        Schema::create('paywarr_calendar_stock', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('gift', 32);
            $table->unsignedInteger('total');
            $table->unsignedInteger('left');
            $table->unique(['year', 'gift'], 'pw_calendar_stock');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('paywarr_calendar_openings') && DB::table('paywarr_calendar_openings')->exists()) {
            throw new RuntimeException('Preserve the calendar ledger before rollback');
        }
        Schema::dropIfExists('paywarr_calendar_stock');
        Schema::dropIfExists('paywarr_calendar_openings');
        Schema::dropIfExists('paywarr_calendar_years');
    }
};
