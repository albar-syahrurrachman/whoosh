<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListSchedulesRequest;
use App\Http\Requests\Admin\SetScheduleStatusRequest;
use App\Http\Resources\ScheduleResource;
use App\Models\Booking;
use App\Models\Schedule;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminScheduleController extends Controller
{
    public function index(ListSchedulesRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $schedules = Schedule::query()
            ->with('train')
            ->withCount('stops')
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('service_date', $filters['date']))
            ->when(isset($filters['train_id']), fn ($query) => $query->where('train_id', $filters['train_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('service_date')
            ->orderBy('trip_code')
            ->paginate($filters['per_page'] ?? 15);

        return ApiResponse::paginated('Daftar jadwal berhasil diambil.', $schedules, ScheduleResource::class, $request);
    }

    public function show(Schedule $schedule): JsonResponse
    {
        $schedule->load(['train', 'stops.station']);

        return ApiResponse::success('Detail jadwal berhasil diambil.', ScheduleResource::make($schedule)->resolve(request()));
    }

    public function setStatus(SetScheduleStatusRequest $request, Schedule $schedule): JsonResponse
    {
        $targetStatus = $request->validated('status');
        $schedule = DB::transaction(function () use ($schedule, $targetStatus): Schedule {
            $schedule = Schedule::query()->lockForUpdate()->findOrFail($schedule->id);

            if ($schedule->status !== $targetStatus) {
                $departureAt = $schedule->stops()
                    ->whereNotNull('departure_at')
                    ->orderBy('stop_order')
                    ->value('departure_at');

                if ($departureAt && CarbonImmutable::parse($departureAt, 'UTC')->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
                    abort(409);
                }
            }

            if ($targetStatus === 'cancelled') {
                $scheduleBookings = Booking::query()
                    ->where('schedule_id', $schedule->id)
                    ->whereIn('status', [Booking::STATUS_PAID, Booking::STATUS_PENDING_PAYMENT])
                    ->lockForUpdate()
                    ->get(['id', 'status']);

                if ($scheduleBookings->contains('status', Booking::STATUS_PAID)) {
                    abort(409);
                }

                Booking::query()
                    ->where('schedule_id', $schedule->id)
                    ->where('status', Booking::STATUS_PENDING_PAYMENT)
                    ->update(['status' => Booking::STATUS_CANCELLED]);
            }

            if ($schedule->status !== $targetStatus) {
                $schedule->status = $targetStatus;
                $schedule->save();
            }

            return $schedule;
        });

        return ApiResponse::success(
            $targetStatus === 'cancelled' ? 'Jadwal berhasil dibatalkan.' : 'Jadwal berhasil diaktifkan kembali.',
            ScheduleResource::make($schedule->load('train'))->resolve($request),
        );
    }
}
