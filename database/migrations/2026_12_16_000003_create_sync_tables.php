<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On the club PC: changes waiting to be sent to the website, oldest first.
        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 40);
            $table->string('row_id', 26);
            $table->string('op', 10); // upsert, delete
            $table->json('row')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        // On the website: what each club's PC needs to fetch. The id is the cursor.
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('table_name', 40);
            $table->string('row_id', 26);
            $table->string('op', 10); // upsert, delete
            $table->dateTime('created_at')->nullable();

            $table->index(['club_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_changes');
        Schema::dropIfExists('sync_outbox');
    }
};
