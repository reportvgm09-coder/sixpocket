<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SINCE = ['wa_booked_since', 'wa_reminder_since', 'wa_changed_since', 'wa_cancelled_since'];

    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignUlid('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12);
            // what it told the customer
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('starts_at')->nullable();
            $table->string('status', 12);
            $table->string('wa_id', 128)->nullable()->index();
            $table->string('reason', 200)->nullable();
            $table->dateTime('sent_at'); // the latest try
            $table->timestamps();
            $table->index(['club_id', 'created_at']);
            $table->index(['status', 'sent_at']);
        });

        // Each message covers bookings made from this moment on; empty is off.
        Schema::table('clubs', function (Blueprint $table) {
            foreach (self::SINCE as $column) {
                $table->dateTime($column)->nullable();
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dateTime('messages_stopped_at')->nullable();
            $table->string('whatsapp_user_id', 128)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['whatsapp_user_id']);
            $table->dropColumn(['messages_stopped_at', 'whatsapp_user_id']);
        });
        Schema::table('clubs', fn (Blueprint $table) => $table->dropColumn(self::SINCE));
        Schema::dropIfExists('messages');
    }
};
