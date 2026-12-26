<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_lines', function (Blueprint $table) {
            $table->unsignedSmallInteger('sent_qty')->default(0);
        });

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->boolean('kitchen')->default(true);
        });

        // Lives on the club PC only; never synced.
        Schema::create('kitchen_slips', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            // No foreign key: a slip outlives a discarded or pruned bill.
            $table->ulid('bill_id')->index();
            $table->date('business_day');
            $table->unsignedInteger('number');
            $table->string('kind', 10);
            $table->json('items');
            $table->string('place');
            $table->string('note', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('printed_at')->nullable();
            $table->dateTime('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['club_id', 'business_day', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_slips');
        Schema::table('menu_categories', fn (Blueprint $table) => $table->dropColumn('kitchen'));
        Schema::table('bill_lines', fn (Blueprint $table) => $table->dropColumn('sent_qty'));
    }
};
