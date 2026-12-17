<?php

namespace App\Support;

use App\Exceptions\ApiConflictException;
use App\Models\Booking;
use App\Models\Schedule;
use App\Models\ScheduleStop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingAvailability
{
    /**
     * @return array{origin: ScheduleStop, destination: ScheduleStop}
     */
    public function resolveSegment(Schedule $schedule, string $originCode, string $destinationCode): array
    {
        $schedule->loadMissing('stops.station');
        $stops = $schedule->stops->keyBy(fn (ScheduleStop $stop): string => $stop->station->code);
        $origin = $stops->get($originCode);
        $destination = $stops->get($destinationCode);

        if (! $origin || ! $origin->departure_at) {
            throw ValidationException::withMessages([
                'origin' => ['Stasiun asal bukan titik keberangkatan pada jadwal ini.'],
            ]);
        }

        if (! $destination || ! $destination->arrival_at) {
            throw ValidationException::withMessages([
                'destination' => ['Stasiun tujuan bukan titik kedatangan pada jadwal ini.'],
            ]);
        }

        if ($origin->stop_order >= $destination->stop_order) {
            throw ValidationException::withMessages([
                'destination' => ['Stasiun tujuan harus berada setelah stasiun asal pada jadwal ini.'],
            ]);
        }

        return ['origin' => $origin, 'destination' => $destination];
    }

    /**
     * @return array{origin: ScheduleStop, destination: ScheduleStop}
     */
    public function ensureBookable(
        Schedule $schedule,
        string $originCode,
        string $destinationCode,
        CarbonImmutable $now,
    ): array {
        $schedule->loadMissing('train', 'stops.station');
        $segment = $this->resolveSegment($schedule, $originCode, $destinationCode);

        $this->ensureScheduleActive($schedule, $segment);

        $departureAt = CarbonImmutable::parse($segment['origin']->departure_at, 'UTC');

        if ($now->greaterThanOrEqualTo($departureAt->subMinutes(30))) {
            throw new ApiConflictException(
                'booking_closed',
                'Booking ditutup 30 menit sebelum keberangkatan.',
            );
        }

        return $segment;
    }

    /**
     * @param  array{origin: ScheduleStop, destination: ScheduleStop}  $segment
     */
    public function ensureScheduleActive(
        Schedule $schedule,
        array $segment,
    ): void {
        if (
            $schedule->status !== 'scheduled'
            || ! $schedule->train->is_active
            || ! $segment['origin']->station->is_active
            || ! $segment['destination']->station->is_active
        ) {
            throw new ApiConflictException(
                'schedule_unavailable',
                'Jadwal, rangkaian, atau stasiun tidak tersedia.',
            );
        }
    }

    /**
     * @return Collection<int, string> Map of seat IDs to "booked" or "held".
     */
    public function reservedSeats(
        Schedule $schedule,
        ScheduleStop $origin,
        ScheduleStop $destination,
        CarbonImmutable $now,
    ): Collection {
        $reservations = DB::table('booking_passengers')
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->join('schedule_stops as reserved_origin', 'reserved_origin.id', '=', 'bookings.origin_stop_id')
            ->join('schedule_stops as reserved_destination', 'reserved_destination.id', '=', 'bookings.destination_stop_id')
            ->where('bookings.schedule_id', $schedule->id)
            ->where(function ($query) use ($now): void {
                $query->where('bookings.status', Booking::STATUS_PAID)
                    ->orWhere(function ($query) use ($now): void {
                        $query->where('bookings.status', Booking::STATUS_PENDING_PAYMENT)
                            ->where('bookings.expires_at', '>', $now->format('Y-m-d H:i:s'));
                    });
            })
            ->where('reserved_origin.stop_order', '<', $destination->stop_order)
            ->where('reserved_destination.stop_order', '>', $origin->stop_order)
            ->get(['booking_passengers.seat_id', 'bookings.status']);

        return $reservations
            ->groupBy('seat_id')
            ->map(fn (Collection $seatReservations): string => $seatReservations
                ->contains(fn (object $reservation): bool => $reservation->status === Booking::STATUS_PAID)
                ? 'booked'
                : 'held');
    }
}
