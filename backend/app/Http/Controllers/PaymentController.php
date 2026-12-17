<?php

namespace App\Http\Controllers;

use App\Contracts\PaymentGateway;
use App\Exceptions\ApiConflictException;
use App\Http\Requests\PayBookingRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Schedule;
use App\Models\User;
use App\Services\TicketService;
use App\Support\ApiResponse;
use App\Support\BookingAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function pay(
        PayBookingRequest $request,
        string $code,
        PaymentGateway $gateway,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $method = $request->validated('method');

        $payment = DB::transaction(function () use ($user, $code, $method, $gateway): Payment {
            $booking = Booking::query()
                ->where('user_id', $user->id)
                ->where('code', $code)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->effectiveStatus() === Booking::STATUS_EXPIRED) {
                throw new ApiConflictException(
                    'payment_expired',
                    'Waktu pembayaran booking telah kedaluwarsa.',
                );
            }

            if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                throw new ApiConflictException(
                    'payment_not_allowed',
                    'Booking tidak dapat dibayar pada status ini.',
                );
            }

            $existing = Payment::query()
                ->where('booking_id', $booking->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->status === Payment::STATUS_PAID) {
                    throw new ApiConflictException(
                        'payment_not_allowed',
                        'Pembayaran yang sudah dibayar tidak dapat diubah.',
                    );
                }

                if ($existing->method === $method) {
                    return $existing;
                }

                return $gateway->update($existing, $method);
            }

            return $gateway->create($booking, $method);
        });

        return ApiResponse::success(
            $payment->wasRecentlyCreated ? 'Instruksi pembayaran simulasi berhasil dibuat.' : 'Instruksi pembayaran simulasi sudah tersedia.',
            PaymentResource::make($payment)->resolve($request),
            $payment->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function simulate(
        Request $request,
        string $code,
        PaymentGateway $gateway,
        BookingAvailability $availability,
        TicketService $ticketService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $payment = DB::transaction(function () use ($user, $code, $gateway, $availability, $ticketService): Payment {
            $booking = Booking::query()
                ->where('user_id', $user->id)
                ->where('code', $code)
                ->firstOrFail();
            $schedule = Schedule::query()
                ->lockForUpdate()
                ->findOrFail($booking->schedule_id);
            $booking = Booking::query()
                ->where('id', $booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->effectiveStatus() === Booking::STATUS_EXPIRED) {
                throw new ApiConflictException(
                    'payment_expired',
                    'Waktu pembayaran booking telah kedaluwarsa.',
                );
            }

            if ($booking->status === Booking::STATUS_CANCELLED) {
                throw new ApiConflictException(
                    'payment_not_allowed',
                    'Booking yang dibatalkan tidak dapat dibayar.',
                );
            }

            $schedule->loadMissing('train', 'stops.station');
            $segment = $availability->resolveSegment(
                $schedule,
                $booking->originStop->station->code,
                $booking->destinationStop->station->code,
            );
            $availability->ensureScheduleActive($schedule, $segment);

            $payment = Payment::query()
                ->where('booking_id', $booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status !== Payment::STATUS_PAID) {
                $payment = $gateway->simulate($payment);
            }

            if ($booking->status !== Booking::STATUS_PAID) {
                $booking->status = Booking::STATUS_PAID;
                $booking->save();
            }

            $ticketService->generateForBooking($booking);

            return $payment;
        });

        return ApiResponse::success(
            'Pembayaran simulasi berhasil diproses.',
            PaymentResource::make($payment)->resolve($request),
        );
    }
}
