<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->string('match_kind', 12)->nullable()->after('customer_name'); // members, non_members
        });

        Schema::create('session_players', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignUlid('play_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position'); // 1 to 4
            $table->char('team', 1)->nullable(); // A or B when four play
            $table->foreignId('customer_id')->nullable()->constrained(); // null is a guest
            $table->timestamps();
            $table->index(['customer_id', 'club_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_players');
        Schema::table('play_sessions', fn (Blueprint $table) => $table->dropColumn('match_kind'));
    }
};
