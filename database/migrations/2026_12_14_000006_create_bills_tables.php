<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->string('access_token', 40)->unique();
            $table->string('customer_name')->nullable();
            $table->string('buyer_gstin', 15)->nullable();
            $table->string('buyer_name')->nullable();
            $table->string('status', 10)->default('open'); // open, paid
            $table->string('discount_type', 10)->nullable(); // amount, percent
            $table->unsignedInteger('discount_value')->nullable();
            $table->string('discount_reason')->nullable();
            // Filled in when the bill is paid; prices include GST.
            $table->unsignedInteger('subtotal_paise')->nullable();
            $table->unsignedInteger('discount_paise')->nullable();
            $table->integer('round_off_paise')->nullable();
            $table->unsignedInteger('total_paise')->nullable();
            $table->string('invoice_number', 16)->nullable()->unique();
            $table->string('financial_year', 4)->nullable();
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['club_id', 'status']);
        });

        Schema::create('play_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('station_id')->constrained();
            $table->foreignUlid('bill_id')->constrained();
            $table->string('customer_name')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('expected_end_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('started_by')->constrained('users');
            $table->foreignId('ended_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['station_id', 'ended_at']);
        });

        Schema::create('session_segments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('play_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->constrained();
            $table->string('mode', 10)->nullable();
            $table->unsignedInteger('rate_paise_per_hour');
            $table->foreignId('tax_category_id')->constrained();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bill_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // time, cafe
            $table->string('description');
            $table->foreignUlid('session_segment_id')->nullable()->constrained();
            $table->foreignId('menu_item_id')->nullable()->constrained();
            $table->unsignedSmallInteger('qty')->default(1);
            $table->unsignedInteger('unit_paise');
            $table->unsignedInteger('total_paise');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->foreignId('tax_category_id')->constrained();
            // GST figures, copied when the bill is paid.
            $table->unsignedInteger('discount_share_paise')->nullable();
            $table->unsignedInteger('tax_rate_bp')->nullable();
            $table->string('hsn_sac', 8)->nullable();
            $table->unsignedInteger('taxable_paise')->nullable();
            $table->unsignedInteger('cgst_paise')->nullable();
            $table->unsignedInteger('sgst_paise')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10); // cash, upi, card
            $table->unsignedInteger('amount_paise');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained();
            $table->string('financial_year', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['club_id', 'financial_year']);
        });

        Schema::create('station_blocks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable(); // empty = until unblocked
            $table->string('reason');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('club_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 40);
            $table->string('subject_type');
            $table->string('subject_id', 26);
            $table->json('data')->nullable();
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['activity_log', 'station_blocks', 'invoice_counters', 'payments', 'bill_lines', 'session_segments', 'play_sessions', 'bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
