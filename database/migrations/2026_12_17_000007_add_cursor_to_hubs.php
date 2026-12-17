<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far the club PC has fetched the change log, as it last said, so the
 * owner can see how many setup changes are still waiting for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hubs', function (Blueprint $table) {
            $table->unsignedBigInteger('cursor')->default(0)->after('pending');
        });
    }

    public function down(): void
    {
        Schema::table('hubs', function (Blueprint $table) {
            $table->dropColumn('cursor');
        });
    }
};
