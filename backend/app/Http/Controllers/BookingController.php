<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiConflictException;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Fare;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\BookingAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->where('user_id', $request->user()->id)
            ->with(['schedule', 'originStop.station', 'destinationStop.station', 'passengers.seat.coach'])
            ->orderByDesc('created_at')
            ->paginate(15);

        return ApiResponse::paginated('Daftar booking berhasil diambil.', $bookings, BookingResource::class, $request);
    }

    public function store(
        StoreBookingRequest $request,
        BookingAvailability $availability,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        try {
            $booking = DB::transaction(function () use ($data, $user, $availability): Booking {
                User::query()->lockForUpdate()->findOrFail($user->id);

                $existing = Booking::query()
                    ->where('user_id', $user->id)
                    ->where('client_request_id', $data['client_request_id'])
                    ->first();

                if ($existing) {
                    return $existing;
                }

                $schedule = Schedule::query()
                    ->lockForUpdate()
                    ->findOrFail($data['schedule_id']);

                $now = CarbonImmutable::now('UTC');
                $segment = $availability->ensureBookable(
                    $schedule,
                    $data['origin'],
                    $data['destination'],
                    $now,
                );
                $departureAt = CarbonImmutable::parse($segment['origin']->departure_at, 'UTC');
                $bookingCutoff = $departureAt->subMinutes(30);

                $expiresAt = $now->addMinutes(15);

                if ($expiresAt->greaterThan($bookingCutoff)) {
                    $expiresAt = $bookingCutoff;
                }

                $activePendingCount = Booking::query()
                    ->where('user_id', $user->id)
                    ->where('status', Booking::STATUS_PENDING_PAYMENT)
                    ->where('expires_at', '>', $now->format('Y-m-d H:i:s'))
                    ->count();

                if ($activePendingCount >= 2) {
                    throw new ApiConflictException(
                        'pending_limit',
                        'Maksimal dua booking pending_payment aktif diperbolehkan.',
                    );
                }

                $fare = Fare::query()
                    ->where('origin_station_id', $segment['origin']->station_id)
                    ->where('destination_station_id', $segment['destination']->station_id)
                    ->where('class', $data['class'])
                    ->first();

                if (! $fare) {
                    throw ValidationException::withMessages([
                        'class' => ['Tarif untuk kelas dan rute yang dipilih tidak tersedia.'],
                    ]);
                }

                $passengers = $data['passengers'];
                $seatIds = array_column($passengers, 'seat_id');
                $seats = Seat::query()
                    ->with('coach')
                    ->whereIn('id', $seatIds)
                    ->get()
                    ->keyBy('id');
                $seatErrors = [];

                foreach ($passengers as $index => $passenger) {
                    $seat = $seats->get($passenger['seat_id']);

                    if (
                        ! $seat
                        || (int) $seat->coach->train_id !== (int) $schedule->train_id
                        || $seat->coach->class !== $data['class']
                    ) {
                        $seatErrors["passengers.{$index}.seat_id"] = [
                            'Kursi harus berasal dari rangkaian jadwal dan kelas yang dipilih.',
                        ];
                    }
                }

                if ($seatErrors !== []) {
                    throw ValidationException::withMessages($seatErrors);
                }

                $reservedSeats = $availability->reservedSeats(
                    $schedule,
                    $segment['origin'],
                    $segment['destination'],
                    $now,
                );

                if ($reservedSeats->keys()->intersect($seatIds)->isNotEmpty()) {
                    throw new ApiConflictException(
                        'seat_taken',
                        'Kursi sudah ditahan atau dibayar untuk segmen tersebut.',
                    );
                }

                $booking = Booking::query()->create([
                    'code' => 'BK-'.Str::upper(Str::random(16)),
                    'user_id' => $user->id,
                    'schedule_id' => $schedule->id,
                    'origin_stop_id' => $segment['origin']->id,
                    'destination_stop_id' => $segment['destination']->id,
                    'class' => $data['class'],
                    'status' => Booking::STATUS_PENDING_PAYMENT,
                    'total_price' => $fare->price * count($passengers),
                    'client_request_id' => $data['client_request_id'],
                    'expires_at' => $expiresAt,
                ]);

                foreach ($passengers as $passenger) {
                    BookingPassenger::query()->create([
                        'booking_id' => $booking->id,
                        'seat_id' => $passenger['seat_id'],
                        'name' => $passenger['name'],
                        'identity_type' => $passenger['identity_type'],
                        'identity_number' => $passenger['identity_number'],
                    ]);
                }

                return $booking;
            });
        } catch (QueryException $exception) {
            $booking = Booking::query()
                ->where('user_id', $user->id)
                ->where('client_request_id', $data['client_request_id'])
                ->first();

            if (! $booking) {
                throw $exception;
            }
        }

        $booking->load([
            'schedule',
            'originStop.station',
            'destinationStop.station',
            'passengers.seat.coach',
        ]);

        return ApiResponse::success(
            $booking->wasRecentlyCreated ? 'Booking berhasil dibuat.' : 'Booking sebelumnya ditemukan.',
            BookingResource::make($booking)->resolve($request),
            $booking->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $booking = $this->findOwnBooking($request->user(), $code);
        $booking->load([
            'schedule',
            'originStop.station',
            'destinationStop.station',
            'passengers.seat.coach',
        ]);

        return ApiResponse::success('Detail booking berhasil diambil.', BookingResource::make($booking)->resolve($request));
    }

    public function cancel(Request $request, string $code): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $booking = DB::transaction(function () use ($user, $code): Booking {
            $booking = Booking::query()
                ->where('user_id', $user->id)
                ->where('code', $code)
                ->lockForUpdate()
                ->firstOrFail();

            $effectiveStatus = $booking->effectiveStatus();

            if ($effectiveStatus === Booking::STATUS_PAID) {
                throw new ApiConflictException(
                    'booking_not_cancellable',
                    'Booking tidak dapat dibatalkan.',
                );
            }

            if ($effectiveStatus === Booking::STATUS_PENDING_PAYMENT) {
                $booking->status = Booking::STATUS_CANCELLED;
                $booking->save();
            } else {
                throw new ApiConflictException(
                    'booking_not_cancellable',
                    'Booking tidak dapat dibatalkan.',
                );
            }

            return $booking;
        });
        $booking->load([
            'schedule',
            'originStop.station',
            'destinationStop.station',
            'passengers.seat.coach',
        ]);

        return ApiResponse::success('Booking berhasil dibatalkan.', BookingResource::make($booking)->resolve($request));
    }

    private function findOwnBooking(User $user, string $code): Booking
    {
        return Booking::query()
            ->where('user_id', $user->id)
            ->where('code', $code)
            ->firstOrFail();
    }
}
