<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** "website" when it was taken there; the cash count names who has that cash. */
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->string('taken_from', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('taken_from'));
    }
};
