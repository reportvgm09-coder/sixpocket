<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('game', 10);
            $table->unsignedTinyInteger('number');
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('map_x');
            $table->unsignedSmallInteger('map_y');
            $table->unsignedSmallInteger('map_w');
            $table->unsignedSmallInteger('map_h');
            $table->smallInteger('rotation')->default(0);
            $table->string('label_side', 10)->default('top');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['club_id', 'game', 'number']);
        });

        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('game', 10);
            $table->string('mode', 10)->nullable(); // PS5 only: single or double
            $table->unsignedInteger('paise_per_hour');
            $table->foreignId('tax_category_id')->constrained();
            $table->timestamps();
            $table->unique(['club_id', 'game', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rates');
        Schema::dropIfExists('stations');
    }
};
