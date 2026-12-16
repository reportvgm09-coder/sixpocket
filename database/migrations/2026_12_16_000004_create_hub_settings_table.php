<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * On the club PC: which website it is paired with, its token (encrypted)
     * and how its sync is going.
     */
    public function up(): void
    {
        Schema::create('hub_settings', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->text('value')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_settings');
    }
};
