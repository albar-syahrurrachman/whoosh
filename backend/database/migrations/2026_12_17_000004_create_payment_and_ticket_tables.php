<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('method', 30);
            $table->string('payment_code', 80)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('status', 30)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique('booking_id');
            $table->index(['status', 'paid_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_passenger_id')->constrained()->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->text('qr_payload');
            $table->string('status', 30)->default('issued');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->unique('booking_passenger_id');
            $table->index(['status', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('payments');
    }
};
