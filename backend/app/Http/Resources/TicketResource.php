<?php

namespace App\Http\Resources;

use App\Models\BookingPassenger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BookingPassenger $passenger */
        $passenger = $this->passenger;
        $booking = $passenger->booking;

        return [
            'code' => $this->code,
            'qr_payload' => $this->qr_payload,
            'status' => $this->status,
            'used_at' => $this->used_at
                ? $this->used_at->setTimezone('Asia/Jakarta')->toIso8601String()
                : null,
            'seat' => [
                'coach_number' => $passenger->seat->coach->coach_number,
                'row_number' => $passenger->seat->row_number,
                'seat_letter' => $passenger->seat->seat_letter,
            ],
            'passenger_name' => $passenger->name,
            'booking_code' => $booking->code,
            'class' => $booking->class,
            'trip_code' => $booking->schedule->trip_code,
            'train_name' => $booking->schedule->train->name,
            'origin' => [
                'code' => $booking->originStop->station->code,
                'name' => $booking->originStop->station->name,
                'departure_at' => $booking->originStop->departure_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
            ],
            'destination' => [
                'code' => $booking->destinationStop->station->code,
                'name' => $booking->destinationStop->station->name,
                'arrival_at' => $booking->destinationStop->arrival_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
            ],
        ];
    }
}
