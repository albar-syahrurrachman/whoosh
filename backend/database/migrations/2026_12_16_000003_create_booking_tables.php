<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('schedule_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_stop_id')->constrained('schedule_stops')->restrictOnDelete();
            $table->foreignId('destination_stop_id')->constrained('schedule_stops')->restrictOnDelete();
            $table->string('class', 30);
            $table->string('status', 30)->default('pending_payment');
            $table->unsignedBigInteger('total_price');
            $table->string('client_request_id', 100);
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['user_id', 'client_request_id']);
            $table->index(['schedule_id', 'status', 'expires_at']);
            $table->index(['user_id', 'status', 'expires_at']);
            $table->index(['schedule_id', 'origin_stop_id', 'destination_stop_id']);
        });

        Schema::create('booking_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('seat_id')->constrained()->restrictOnDelete();
            $table->text('name');
            $table->text('identity_type');
            $table->text('identity_number');
            $table->timestamps();

            $table->unique(['booking_id', 'seat_id']);
            $table->index('seat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_passengers');
        Schema::dropIfExists('bookings');
    }
};
