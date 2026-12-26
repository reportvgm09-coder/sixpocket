<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16);
            $table->char('code_hash', 64)->nullable(); // stays empty when the number isn't a member's
            $table->unsignedTinyInteger('tries')->default(0);
            $table->dateTime('sent_at')->index();
            $table->dateTime('used_at')->nullable();
        });

        Schema::create('member_logins', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('membership_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 16);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('last_seen_at');
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_logins');
        Schema::dropIfExists('login_codes');
    }
};
