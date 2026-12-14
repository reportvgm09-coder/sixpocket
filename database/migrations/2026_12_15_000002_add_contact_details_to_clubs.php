<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->string('phone', 13)->nullable();    // +91XXXXXXXXXX, for Call
            $table->string('whatsapp', 12)->nullable(); // 91XXXXXXXXXX, for wa.me links
            $table->string('maps_url')->nullable();     // Google Maps link, for Directions
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn(['phone', 'whatsapp', 'maps_url']);
        });
    }
};
