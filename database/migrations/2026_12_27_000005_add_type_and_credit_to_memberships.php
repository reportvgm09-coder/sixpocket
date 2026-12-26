<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Credit becomes a switch on the membership, with one limit for the club, in
 * place of an account with its own limit for each customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('type', 10)->default('member')->after('customer_id');
            $table->boolean('credit')->default(false)->after('type');
        });
        Schema::table('clubs', fn (Blueprint $table) => $table->unsignedInteger('credit_limit_paise')->default(200000));

        foreach (DB::table('credit_accounts')->where('active', true)->get() as $account) {
            DB::table('memberships')->where('club_id', $account->club_id)->where('customer_id', $account->customer_id)
                ->whereNull('ended_at')->update(['credit' => true]);
        }
        Schema::drop('credit_accounts');

        // Changes still waiting for the club PC name a table that is gone.
        DB::table('sync_changes')->where('table_name', 'credit_accounts')->delete();
    }

    public function down(): void
    {
        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->boolean('active')->default(false);
            $table->integer('limit_paise')->default(0);
            $table->timestamps();
            $table->unique(['club_id', 'customer_id']);
        });
        Schema::table('clubs', fn (Blueprint $table) => $table->dropColumn('credit_limit_paise'));
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn(['type', 'credit']));
    }
};
