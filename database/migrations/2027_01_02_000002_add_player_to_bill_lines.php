<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The player in a members match who had a café item; null is shared. */
    public function up(): void
    {
        Schema::table('bill_lines', function (Blueprint $table) {
            // No foreign key: changing a match's players replaces their rows.
            $table->ulid('session_player_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bill_lines', fn (Blueprint $table) => $table->dropColumn('session_player_id'));
    }
};
