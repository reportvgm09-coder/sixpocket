<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 13)->nullable()->unique(); // +91XXXXXXXXXX; empty once removed
            $table->string('name');
            $table->timestamp('blocked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('station_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->string('code', 7)->unique();
            $table->string('access_token', 40)->unique();
            $table->string('source', 10); // online, phone
            $table->string('mode', 10)->nullable(); // PS5: single or double
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('quoted_paise');
            $table->string('status', 12)->default('booked'); // booked, checked_in, completed, cancelled, no_show
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->foreignUlid('play_session_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->string('created_ip', 45)->nullable();
            $table->string('request_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['station_id', 'starts_at']);
            $table->index(['club_id', 'status', 'starts_at']);
        });

        Schema::table('play_sessions', function (Blueprint $table) {
            $table->foreignUlid('booking_id')->nullable()->after('bill_id')->constrained();
        });

        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0 = Sunday, as Carbon's dayOfWeek
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable(); // at or before opens_at means after midnight
            $table->boolean('closed')->default(false);
            $table->timestamps();
            $table->unique(['club_id', 'weekday']);
        });

        Schema::create('special_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('closed')->default(false);
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['club_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_id');
        });
        foreach (['special_days', 'opening_hours', 'bookings', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
