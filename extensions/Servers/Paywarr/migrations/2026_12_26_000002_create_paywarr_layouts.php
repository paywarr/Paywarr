<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paywarr_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('design', 128)->index();
            $table->longText('document');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paywarr_layouts');
    }
};
