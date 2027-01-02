<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each member has a code of their own to sign in with, in place of a new one
 * sent every time. Members from before have none until the club gives one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('code_hash')->nullable()->after('credit');
            $table->dateTime('code_made_at')->nullable()->after('code_hash'); // the newest wins between the PC and the website
        });
        Schema::dropIfExists('login_codes');
    }

    public function down(): void
    {
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16);
            $table->char('code_hash', 64)->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->dateTime('sent_at')->index();
            $table->dateTime('used_at')->nullable();
        });
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn(['code_hash', 'code_made_at']));
    }
};
