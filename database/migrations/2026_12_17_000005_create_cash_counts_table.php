<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A count of the cash drawer (admin design, 8.2 and 10.1). The period it
 * covers is stored as figures, so later changes can't alter it. Written on
 * the PC (or the website counter for a club without one) and sent up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_counts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->timestamp('counted_at');
            $table->foreignId('counted_by')->constrained('users');
            $table->timestamp('since_at')->nullable();
            $table->unsignedInteger('float_paise');
            $table->unsignedInteger('cash_in_paise');
            $table->unsignedInteger('paid_out_paise');
            $table->integer('expected_paise');
            $table->unsignedInteger('counted_paise');
            $table->unsignedInteger('left_paise');
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['club_id', 'counted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_counts');
    }
};
