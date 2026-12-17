<?php

namespace App\Http\Controllers;

use App\Http\Requests\SeatMapRequest;
use App\Models\Schedule;
use App\Support\ApiResponse;
use App\Support\BookingAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class ScheduleSeatController extends Controller
{
    public function __invoke(
        SeatMapRequest $request,
        Schedule $schedule,
        BookingAvailability $availability,
    ): JsonResponse {
        $segment = $availability->ensureBookable(
            $schedule,
            $request->validated('origin'),
            $request->validated('destination'),
            CarbonImmutable::now('UTC'),
        );
        $schedule->loadMissing('train.coaches.seats');
        $reservedSeats = $availability->reservedSeats(
            $schedule,
            $segment['origin'],
            $segment['destination'],
            CarbonImmutable::now('UTC'),
        );

        $coaches = $schedule->train->coaches
            ->sortBy('coach_number')
            ->values()
            ->map(fn ($coach): array => [
                'coach_number' => $coach->coach_number,
                'class' => $coach->class,
                'seats' => $coach->seats
                    ->sortBy(fn ($seat): string => sprintf('%05d-%s', $seat->row_number, $seat->seat_letter))
                    ->values()
                    ->map(fn ($seat): array => [
                        'id' => $seat->id,
                        'row_number' => $seat->row_number,
                        'seat_letter' => $seat->seat_letter,
                        'status' => $reservedSeats->get($seat->id, 'available'),
                    ]),
            ]);

        return ApiResponse::success('Denah kursi berhasil diambil.', [
            'schedule_id' => $schedule->id,
            'trip_code' => $schedule->trip_code,
            'origin' => [
                'code' => $segment['origin']->station->code,
                'name' => $segment['origin']->station->name,
                'stop_order' => $segment['origin']->stop_order,
            ],
            'destination' => [
                'code' => $segment['destination']->station->code,
                'name' => $segment['destination']->station->name,
                'stop_order' => $segment['destination']->stop_order,
            ],
            'coaches' => $coaches,
        ]);
    }
}
