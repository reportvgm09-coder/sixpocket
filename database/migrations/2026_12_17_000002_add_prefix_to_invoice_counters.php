<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each financial year's numbering keeps the prefix it started with, so a
 * prefix the owner changes mid-year starts with the next year (admin
 * design, 9.1) and this year's numbers stay consecutive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_counters', function (Blueprint $table) {
            $table->string('prefix', 4)->nullable()->after('financial_year');
        });

        foreach (DB::table('clubs')->get(['id', 'invoice_prefix']) as $club) {
            DB::table('invoice_counters')->where('club_id', $club->id)->update(['prefix' => $club->invoice_prefix]);
        }
    }

    public function down(): void
    {
        Schema::table('invoice_counters', function (Blueprint $table) {
            $table->dropColumn('prefix');
        });
    }
};
