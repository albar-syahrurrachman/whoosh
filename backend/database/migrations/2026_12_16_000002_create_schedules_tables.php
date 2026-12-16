<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('train_id')->constrained()->restrictOnDelete();
            $table->string('trip_code', 50);
            $table->date('service_date');
            $table->string('status', 30)->default('scheduled');
            $table->timestamps();

            $table->unique(['trip_code', 'service_date']);
            $table->index(['service_date', 'status']);
            $table->index(['train_id', 'service_date']);
        });

        Schema::create('schedule_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->unsignedSmallInteger('stop_order');
            $table->timestamp('arrival_at')->nullable();
            $table->timestamp('departure_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'stop_order']);
            $table->unique(['schedule_id', 'station_id']);
            $table->index(['station_id', 'departure_at']);
            $table->index(['station_id', 'arrival_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_stops');
        Schema::dropIfExists('schedules');
    }
};
