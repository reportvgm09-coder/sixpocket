<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Customers and credit (step 4): a customer id that travels between the
 * website and the club PC, who may play on credit, and every charge and
 * repayment as its own signed row. A balance is their sum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->ulid('uid')->nullable()->after('id');
        });
        foreach (DB::table('customers')->pluck('id') as $id) {
            DB::table('customers')->where('id', $id)->update(['uid' => strtolower((string) Str::ulid())]);
        }
        Schema::table('customers', function (Blueprint $table) {
            $table->unique('uid');
        });

        Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('club_id')->constrained()->nullOnDelete();
        });

        Schema::table('cash_counts', function (Blueprint $table) {
            $table->integer('repayments_paise')->default(0)->after('cash_in_paise');
        });

        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->boolean('active')->default(false);
            $table->integer('limit_paise')->default(0);
            $table->timestamps();
            $table->unique(['club_id', 'customer_id']);
        });

        Schema::create('credit_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->string('type', 10);
            $table->integer('amount_paise'); // signed: what it adds to the amount owed
            $table->string('method', 8)->nullable();
            // No foreign key: the club PC keeps the entry after it prunes the bill.
            $table->ulid('bill_id')->nullable()->index();
            $table->string('note', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('source', 8);
            $table->timestamps();
            $table->index(['club_id', 'customer_id']);
            $table->index(['club_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('credit_accounts');
        Schema::table('cash_counts', fn (Blueprint $table) => $table->dropColumn('repayments_paise'));
        Schema::table('bills', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_id'));
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['uid']);
            $table->dropColumn('uid');
        });
    }
};
