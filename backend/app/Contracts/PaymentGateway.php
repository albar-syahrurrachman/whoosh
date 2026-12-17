<?php

namespace App\Contracts;

use App\Models\Booking;
use App\Models\Payment;

interface PaymentGateway
{
    public function create(Booking $booking, string $method): Payment;

    public function update(Payment $payment, string $method): Payment;

    public function simulate(Payment $payment): Payment;
}
