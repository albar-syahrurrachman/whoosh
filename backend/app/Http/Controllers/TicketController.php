<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiConflictException;
use App\Http\Resources\TicketResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index(Request $request, string $code): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $booking = Booking::query()
            ->where('user_id', $user->id)
            ->where('code', $code)
            ->with([
                'schedule.train',
                'originStop.station',
                'destinationStop.station',
                'tickets.passenger.seat.coach',
                'tickets.passenger.booking.schedule.train',
                'tickets.passenger.booking.originStop.station',
                'tickets.passenger.booking.destinationStop.station',
            ])
            ->firstOrFail();

        if ($booking->effectiveStatus() !== Booking::STATUS_PAID) {
            throw new ApiConflictException(
                'booking_not_paid',
                'E-tiket hanya tersedia untuk booking yang sudah dibayar.',
            );
        }

        return ApiResponse::success(
            'E-tiket berhasil diambil.',
            TicketResource::collection($booking->tickets)->resolve($request),
        );
    }
}
