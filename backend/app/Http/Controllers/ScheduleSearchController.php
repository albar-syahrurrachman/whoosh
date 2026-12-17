<?php

namespace App\Http\Controllers;

use App\Models\Fare;
use App\Models\Station;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ScheduleSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin' => [
                'bail',
                'required',
                'string',
                Rule::exists('stations', 'code')->where('is_active', true),
            ],
            'destination' => [
                'bail',
                'required',
                'string',
                'different:origin',
                Rule::exists('stations', 'code')->where('is_active', true),
            ],
            'date' => ['bail', 'required', 'date_format:Y-m-d'],
        ], [
            'origin.required' => 'Stasiun asal wajib diisi.',
            'origin.string' => 'Stasiun asal tidak valid.',
            'origin.exists' => 'Stasiun asal tidak ditemukan atau tidak aktif.',
            'destination.required' => 'Stasiun tujuan wajib diisi.',
            'destination.string' => 'Stasiun tujuan tidak valid.',
            'destination.different' => 'Stasiun asal dan tujuan harus berbeda.',
            'destination.exists' => 'Stasiun tujuan tidak ditemukan atau tidak aktif.',
            'date.required' => 'Tanggal keberangkatan wajib diisi.',
            'date.date_format' => 'Tanggal harus menggunakan format YYYY-MM-DD.',
        ]);

        $stations = Station::query()
            ->whereIn('code', [$validated['origin'], $validated['destination']])
            ->where('is_active', true)
            ->get()
            ->keyBy('code');
        $origin = $stations->get($validated['origin']);
        $destination = $stations->get($validated['destination']);

        $localDay = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $validated['date'],
            'Asia/Jakarta',
        );
        $dayStartUtc = $localDay->utc()->format('Y-m-d H:i:s');
        $nextDayStartUtc = $localDay->addDay()->utc()->format('Y-m-d H:i:s');
        $nowUtc = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        $schedules = DB::table('schedule_stops as origin_stops')
            ->join('schedule_stops as destination_stops', function (JoinClause $join): void {
                $join->on('destination_stops.schedule_id', '=', 'origin_stops.schedule_id')
                    ->whereColumn('destination_stops.stop_order', '>', 'origin_stops.stop_order');
            })
            ->join('schedules', 'schedules.id', '=', 'origin_stops.schedule_id')
            ->join('trains', 'trains.id', '=', 'schedules.train_id')
            ->where('schedules.status', 'scheduled')
            ->where('trains.is_active', true)
            ->where('origin_stops.station_id', $origin->id)
            ->where('destination_stops.station_id', $destination->id)
            ->whereNotNull('origin_stops.departure_at')
            ->whereNotNull('destination_stops.arrival_at')
            ->where('origin_stops.departure_at', '>=', $dayStartUtc)
            ->where('origin_stops.departure_at', '<', $nextDayStartUtc)
            ->where('origin_stops.departure_at', '>', $nowUtc)
            ->orderBy('origin_stops.departure_at')
            ->get([
                'schedules.id as schedule_id',
                'schedules.trip_code',
                'trains.code as train_code',
                'trains.name as train_name',
                'origin_stops.departure_at',
                'destination_stops.arrival_at',
            ]);

        $fares = Fare::query()
            ->where('origin_station_id', $origin->id)
            ->where('destination_station_id', $destination->id)
            ->orderByDesc('price')
            ->get(['class', 'price'])
            ->map(fn (Fare $fare): array => [
                'class' => $fare->class,
                'price' => $fare->price,
            ])
            ->values();

        $data = $schedules->map(function (object $schedule) use ($fares, $origin, $destination): array {
            $departure = CarbonImmutable::parse($schedule->departure_at, 'UTC');
            $arrival = CarbonImmutable::parse($schedule->arrival_at, 'UTC');

            return [
                'schedule_id' => $schedule->schedule_id,
                'trip_code' => $schedule->trip_code,
                'train' => [
                    'code' => $schedule->train_code,
                    'name' => $schedule->train_name,
                ],
                'origin' => [
                    'code' => $origin->code,
                    'name' => $origin->name,
                ],
                'destination' => [
                    'code' => $destination->code,
                    'name' => $destination->name,
                ],
                'departure_at' => $departure->setTimezone('Asia/Jakarta')->toIso8601String(),
                'arrival_at' => $arrival->setTimezone('Asia/Jakarta')->toIso8601String(),
                'duration_minutes' => (int) $departure->diffInMinutes($arrival),
                'fares' => $fares,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil ditemukan.',
            'data' => $data,
        ]);
    }
}
