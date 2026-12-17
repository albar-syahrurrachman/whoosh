<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class TicketService
{
    public function __construct(private readonly TicketSigner $signer) {}

    public function generateForBooking(Booking $booking): void
    {
        $booking->loadMissing([
            'schedule.train',
            'originStop.station',
            'destinationStop.station',
            'passengers.seat.coach',
        ]);
        $origin = $booking->originStop;
        $destination = $booking->destinationStop;

        foreach ($booking->passengers->values() as $index => $passenger) {
            if (Ticket::query()->where('booking_passenger_id', $passenger->id)->exists()) {
                continue;
            }

            $ticketCode = 'TKT-'.Str::upper(Str::random(24));
            $payload = [
                'ticket_code' => $ticketCode,
                'booking_code' => $booking->code,
                'schedule_id' => $booking->schedule_id,
                'trip_code' => $booking->schedule->trip_code,
                'train_name' => $booking->schedule->train->name,
                'class' => $booking->class,
                'passenger_name' => $passenger->name,
                'origin_code' => $origin->station->code,
                'origin_name' => $origin->station->name,
                'destination_code' => $destination->station->code,
                'destination_name' => $destination->station->name,
                'departure_at' => $origin->departure_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
                'arrival_at' => $destination->arrival_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
                'passenger_index' => $index + 1,
                'coach_number' => $passenger->seat->coach->coach_number,
                'row_number' => $passenger->seat->row_number,
                'seat_letter' => $passenger->seat->seat_letter,
                'issued_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            ];

            Ticket::query()->create([
                'booking_passenger_id' => $passenger->id,
                'code' => $ticketCode,
                'qr_payload' => $this->signer->sign($payload),
                'status' => Ticket::STATUS_ISSUED,
            ]);
        }
    }

    public function verifyPayload(string $payload): ?array
    {
        $decoded = $this->signer->verify($payload);

        if (
            $decoded === null
            || ! isset($decoded['ticket_code'], $decoded['booking_code'], $decoded['schedule_id'])
            || ! is_string($decoded['ticket_code'])
            || ! is_string($decoded['booking_code'])
            || ! is_int($decoded['schedule_id'])
        ) {
            return null;
        }

        return $decoded;
    }

    public function destinationArrivalAt(Ticket $ticket): ?CarbonImmutable
    {
        $ticket->loadMissing(
            'passenger.booking.destinationStop',
        );

        return $ticket->passenger->booking->destinationStop->arrival_at;
    }
}
