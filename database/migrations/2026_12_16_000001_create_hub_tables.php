<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->string('app_version', 20);
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('caught_up_at')->nullable();
            $table->unsignedInteger('pending')->default(0);
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['club_id', 'revoked_at']);
        });

        Schema::create('hub_pairing_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->index();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_pairing_codes');
        Schema::dropIfExists('hubs');
    }
};
