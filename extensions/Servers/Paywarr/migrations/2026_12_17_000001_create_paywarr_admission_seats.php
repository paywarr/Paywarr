<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shop admission capacity (issue #151). Additive: the admission records and
 * account bindings stay the authority for who is admitted; these tables only
 * count seats, keep grant terms (expiry) and paid-admission attempts.
 * Both pools start unlimited (null), so existing installs behave as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('paywarr_admission_pools')) {
            Schema::create('paywarr_admission_pools', function (Blueprint $table) {
                $table->id();
                $table->string('pool', 16)->unique();
                // null: unlimited; 0: no new seats.
                $table->unsignedInteger('capacity')->nullable();
                // null: admission lasts until revoked.
                $table->unsignedInteger('validity_days')->nullable();
                $table->unsignedInteger('version')->default(0);
                // Written first in every allocation: the row lock that serializes the pool on MariaDB and SQLite.
                $table->unsignedBigInteger('allocations')->default(0);
                $table->timestamps();
            });
            foreach (['ordinary', 'premium'] as $pool) {
                DB::table('paywarr_admission_pools')->insert(['pool' => $pool, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (!Schema::hasTable('paywarr_admission_seats')) {
            Schema::create('paywarr_admission_seats', function (Blueprint $table) {
                $table->id();
                // AdmissionStore::key(email): the identity of the admission record.
                $table->string('identity', 80)->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('pool', 16);
                // reserved, active, released; review: a payment that needs a person.
                $table->string('state', 16)->index();
                $table->string('source', 24);
                $table->unsignedBigInteger('reserved_until')->nullable();
                $table->unsignedBigInteger('granted_at')->nullable();
                $table->unsignedBigInteger('expires_at')->nullable();
                $table->unsignedBigInteger('released_at')->nullable();
                $table->string('release_reason', 24)->nullable();
                // Set while the seat is reserved or active: one live seat per identity, enforced by the database.
                $table->string('live_identity', 80)->nullable()->unique();
                // Paid admission: the one native invoice of this attempt.
                $table->unsignedBigInteger('invoice_id')->nullable()->unique();
                $table->text('terms')->nullable();
                $table->timestamps();
                $table->index(['pool', 'state']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('paywarr_admission_seats');
        Schema::dropIfExists('paywarr_admission_pools');
    }
};
