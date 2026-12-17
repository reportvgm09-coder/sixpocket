<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The money reports read bills by when they were paid and games by when
 * they started (admin design, 7.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->index(['club_id', 'status', 'paid_at']);
        });
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->index(['club_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropIndex(['club_id', 'status', 'paid_at']);
        });
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->dropIndex(['club_id', 'started_at']);
        });
    }
};
