<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The booking rules and the counter's minimum charge move from the code
 * into the club, so the owner can change them (admin design, 9.6). The
 * defaults are the values the code used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->unsignedSmallInteger('window_days')->default(3);
            $table->unsignedSmallInteger('staff_window_days')->default(30);
            $table->string('durations', 60)->default('60,90,120,180'); // booking lengths in minutes
            $table->unsignedSmallInteger('min_minutes')->default(60);  // the shortest booking
            $table->unsignedSmallInteger('max_upcoming_per_phone')->default(2);
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->unsignedSmallInteger('walkin_hold_minutes')->default(60);
            $table->unsignedSmallInteger('billing_minimum_minutes')->default(30);
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn(['window_days', 'staff_window_days', 'durations', 'min_minutes', 'max_upcoming_per_phone', 'grace_minutes', 'walkin_hold_minutes', 'billing_minimum_minutes']);
        });
    }
};
