<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses (admin design, 7.3 and 10.1). Categories are written on the
 * website and sent down. The owner's expenses stay on the website; paid-outs
 * from the counter's cash drawer are written on the PC and sent up, so they
 * have ULID keys like the other rows the PC writes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('hidden')->default(false);
            $table->timestamps();
            $table->unique(['club_id', 'name']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('expense_category_id')->constrained();
            $table->date('spent_on');
            $table->unsignedInteger('amount_paise');
            $table->string('method', 10);
            $table->string('note', 200)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('source', 10);
            $table->timestamps();
            $table->index(['club_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
