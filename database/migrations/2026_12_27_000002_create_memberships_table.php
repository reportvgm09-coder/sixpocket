<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Not unique per customer: the counter and the owner may each add the
        // same person while the club PC is offline. Ending one ends them all.
        Schema::create('memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('added_by')->nullable()->constrained('users');
            $table->foreignId('ended_by')->nullable()->constrained('users');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->index(['club_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
