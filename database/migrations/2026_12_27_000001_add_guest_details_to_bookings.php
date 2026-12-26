<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('guest_name', 40)->nullable()->after('customer_id'); // as typed on the site
            $table->boolean('whatsapp')->default(true)->after('source');        // may be messaged about it
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['guest_name', 'whatsapp']));
    }
};
