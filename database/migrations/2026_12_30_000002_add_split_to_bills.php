<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A split bill stays as a record (status "split"); each payer's share is a bill of its own. */
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->ulid('split_from_id')->nullable()->index()->after('club_id');
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropIndex(['split_from_id']);
            $table->dropColumn('split_from_id');
        });
    }
};
