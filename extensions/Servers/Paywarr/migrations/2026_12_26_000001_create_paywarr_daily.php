<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One total for each day, figure and source (docs/insights.md). No people and no titles. Additive: without rows nothing changes. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('paywarr_daily')) {
            Schema::create('paywarr_daily', function (Blueprint $table) {
                $table->id();
                $table->date('day');
                $table->string('figure', 24);
                // A currency, or a hash of the service or media server the number came from.
                $table->string('source', 64);
                $table->string('name', 120)->default('');
                $table->decimal('value', 18, 4);
                $table->unique(['figure', 'source', 'day']);
                $table->index('day');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('paywarr_daily');
    }
};
