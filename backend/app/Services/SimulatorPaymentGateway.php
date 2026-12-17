<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class SimulatorPaymentGateway implements PaymentGateway
{
    public function update(Payment $payment, string $method): Payment
    {
        $prefix = match ($method) {
            'virtual_account' => 'SIMULASI-VA',
            'qris' => 'SIMULASI-QRIS',
            'ewallet' => 'SIMULASI-EW',
        };

        $payment->method = $method;
        $payment->payment_code = $prefix.'-'.Str::upper(Str::random(16));
        $payment->save();

        return $payment;
    }

    public function create(Booking $booking, string $method): Payment
    {
        $prefix = match ($method) {
            'virtual_account' => 'SIMULASI-VA',
            'qris' => 'SIMULASI-QRIS',
            'ewallet' => 'SIMULASI-EW',
        };

        return Payment::query()->create([
            'booking_id' => $booking->id,
            'provider' => 'simulator',
            'method' => $method,
            'payment_code' => $prefix.'-'.Str::upper(Str::random(16)),
            'amount' => $booking->total_price,
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    public function simulate(Payment $payment): Payment
    {
        if ($payment->status !== Payment::STATUS_PAID) {
            $payment->status = Payment::STATUS_PAID;
            $payment->paid_at = CarbonImmutable::now('UTC');
            $payment->save();
        }

        return $payment;
    }
}
