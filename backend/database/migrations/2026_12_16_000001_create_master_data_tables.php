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
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('city');
            $table->unsignedSmallInteger('line_order')->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('trains', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('coaches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('train_id')->constrained()->cascadeOnDelete();
            $table->string('coach_number', 20);
            $table->string('class', 30)->index();
            $table->timestamps();

            $table->unique(['train_id', 'coach_number']);
        });

        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('row_number');
            $table->char('seat_letter', 1);
            $table->timestamps();

            $table->unique(['coach_id', 'row_number', 'seat_letter']);
            $table->index(['coach_id', 'row_number']);
        });

        Schema::create('fares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('origin_station_id')->constrained('stations')->restrictOnDelete();
            $table->foreignId('destination_station_id')->constrained('stations')->restrictOnDelete();
            $table->string('class', 30);
            $table->unsignedInteger('price');
            $table->timestamps();

            $table->unique(['origin_station_id', 'destination_station_id', 'class']);
            $table->index(['origin_station_id', 'destination_station_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fares');
        Schema::dropIfExists('seats');
        Schema::dropIfExists('coaches');
        Schema::dropIfExists('trains');
        Schema::dropIfExists('stations');
    }
};
