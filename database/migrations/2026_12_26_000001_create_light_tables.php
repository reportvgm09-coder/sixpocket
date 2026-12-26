<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Both live on the club PC only; never synced.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('light_boards', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('address', 30)->unique();
            $table->text('password')->nullable(); // sealed with SecretBox
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('last_answered_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('light_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('light_board_id')->constrained()->cascadeOnDelete();
            // No foreign key: stations are the website's, and come and go with it.
            $table->unsignedBigInteger('station_id')->unique();
            $table->unsignedTinyInteger('relay');
            $table->boolean('is_on')->nullable(); // as the board last said
            $table->dateTime('hand_until')->nullable();
            $table->dateTime('test_until')->nullable();
            $table->timestamps();
            $table->unique(['light_board_id', 'relay']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('light_channels');
        Schema::dropIfExists('light_boards');
    }
};
