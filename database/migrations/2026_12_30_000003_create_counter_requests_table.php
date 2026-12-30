<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What staff ask the club PC to do from the website. On the PC the same
     * table holds the ones it has handled and its answers.
     */
    public function up(): void
    {
        Schema::create('counter_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->unsignedBigInteger('user_id');
            $table->string('name', 30);
            $table->json('input');
            $table->string('status', 10); // waiting, taken, done, refused, expired
            $table->text('error')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('sent_at')->nullable(); // on the PC: the website has the answer
            $table->timestamps();
            $table->index(['club_id', 'status']);
        });

        Schema::table('hubs', fn (Blueprint $table) => $table->timestamp('watched_until')->nullable());
    }

    public function down(): void
    {
        Schema::table('hubs', fn (Blueprint $table) => $table->dropColumn('watched_until'));
        Schema::dropIfExists('counter_requests');
    }
};
