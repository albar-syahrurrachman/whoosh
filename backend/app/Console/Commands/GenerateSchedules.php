<?php

namespace App\Console\Commands;

use App\Models\Schedule;
use App\Models\ScheduleStop;
use App\Models\Station;
use App\Models\Train;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateSchedules extends Command
{
    protected $signature = 'schedules:generate {--days=30 : Number of service days to generate (1-365)}';

    protected $description = 'Generate idempotent dummy train schedules';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);

        if ($days === false || $days < 1 || $days > 365) {
            $this->error('Opsi --days harus berupa bilangan bulat antara 1 dan 365.');

            return self::FAILURE;
        }

        $generationError = DB::transaction(function () use ($days): ?string {
            $stationCodes = ['HLM', 'KAW', 'PDL', 'TGL'];
            $stationRows = Station::query()
                ->whereIn('code', $stationCodes)
                ->get();
            $inactiveStations = $stationRows->where('is_active', false);

            if ($inactiveStations->isNotEmpty()) {
                return 'Stasiun nonaktif: '.$inactiveStations->pluck('name')->implode(', ').'.';
            }

            $missingStationCodes = array_diff($stationCodes, $stationRows->pluck('code')->all());

            if ($missingStationCodes !== []) {
                return 'Stasiun belum tersedia: '.implode(', ', $missingStationCodes).'.';
            }

            $stations = $stationRows->keyBy('code');
            $trainStarts = [
                'WHOOSH-001' => ['hour' => 6, 'direction' => 'outbound'],
                'WHOOSH-002' => ['hour' => 7, 'direction' => 'outbound'],
                'WHOOSH-003' => ['hour' => 6, 'direction' => 'inbound'],
                'WHOOSH-004' => ['hour' => 7, 'direction' => 'inbound'],
            ];
            $trainCodes = array_keys($trainStarts);
            $trains = Train::query()
                ->whereIn('code', $trainCodes)
                ->where('is_active', true)
                ->orderBy('code')
                ->lockForUpdate()
                ->get(['id', 'code']);

            if ($trains->isEmpty()) {
                return null;
            }

            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
            $firstServiceDate = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            $tripDefinitions = [];

            foreach ($trains->values() as $train) {
                $start = $trainStarts[$train->code];
                $initialDirection = $start['direction'];

                for ($hour = $start['hour']; $hour <= 20; $hour += 2) {
                    $hourOffset = intdiv($hour - $start['hour'], 2);
                    $direction = $hourOffset % 2 === 0
                        ? $initialDirection
                        : ($initialDirection === 'outbound' ? 'inbound' : 'outbound');
                    $directionCode = $direction === 'outbound' ? 'OUT' : 'IN';

                    $tripDefinitions[] = [
                        'train' => $train,
                        'direction' => $direction,
                        'trip_code' => sprintf('%s-%s-%02d00', $train->code, $directionCode, $hour),
                        'departure_time' => sprintf('%02d:00', $hour),
                        'station_codes' => $direction === 'outbound'
                            ? $stationCodes
                            : array_reverse($stationCodes),
                    ];
                }
            }

            $tripCodes = array_column($tripDefinitions, 'trip_code');
            $serviceDateStart = $firstServiceDate->toDateString();
            $serviceDateEnd = $firstServiceDate->addDays($days - 1)->toDateString();
            $existingScheduleKeys = Schedule::query()
                ->whereIn('trip_code', $tripCodes)
                ->whereBetween('service_date', [$serviceDateStart, $serviceDateEnd])
                ->get(['trip_code', 'service_date'])
                ->mapWithKeys(fn (Schedule $schedule): array => [
                    $schedule->trip_code.'|'.$schedule->service_date->toDateString() => true,
                ]);
            $scheduleRows = [];

            for ($day = 0; $day < $days; $day++) {
                $serviceDate = $firstServiceDate->addDays($day)->toDateString();

                foreach ($tripDefinitions as $trip) {
                    $key = $trip['trip_code'].'|'.$serviceDate;

                    if ($existingScheduleKeys->has($key)) {
                        continue;
                    }

                    $scheduleRows[] = [
                        'train_id' => $trip['train']->id,
                        'trip_code' => $trip['trip_code'],
                        'service_date' => $serviceDate,
                        'status' => 'scheduled',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($scheduleRows, 100) as $scheduleChunk) {
                Schedule::query()->insertOrIgnore($scheduleChunk);
            }

            if ($scheduleRows !== []) {
                $schedules = Schedule::query()
                    ->whereIn('trip_code', $tripCodes)
                    ->whereBetween('service_date', [$serviceDateStart, $serviceDateEnd])
                    ->get(['id', 'trip_code', 'service_date'])
                    ->keyBy(fn (Schedule $schedule): string => $schedule->trip_code.'|'.$schedule->service_date->toDateString());
                $stopRows = [];
                $arrivalOffsets = [0, 20, 45, 60];

                for ($day = 0; $day < $days; $day++) {
                    $serviceDate = $firstServiceDate->addDays($day)->toDateString();

                    foreach ($tripDefinitions as $trip) {
                        $key = $trip['trip_code'].'|'.$serviceDate;

                        if ($existingScheduleKeys->has($key)) {
                            continue;
                        }

                        $schedule = $schedules->get($key);
                        $departure = CarbonImmutable::parse(
                            $serviceDate.' '.$trip['departure_time'],
                            'Asia/Jakarta',
                        );

                        foreach ($trip['station_codes'] as $stopIndex => $stationCode) {
                            $arrival = $stopIndex === 0
                                ? null
                                : $departure->addMinutes($arrivalOffsets[$stopIndex]);
                            $stopDeparture = $stopIndex === count($trip['station_codes']) - 1
                                ? null
                                : $departure->addMinutes($stopIndex === 0 ? 0 : $arrivalOffsets[$stopIndex] + 2);

                            $stopRows[] = [
                                'schedule_id' => $schedule->id,
                                'station_id' => $stations->get($stationCode)->id,
                                'stop_order' => $stopIndex + 1,
                                'arrival_at' => $arrival?->utc()->format('Y-m-d H:i:s'),
                                'departure_at' => $stopDeparture?->utc()->format('Y-m-d H:i:s'),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }
                }

                foreach (array_chunk($stopRows, 100) as $stopChunk) {
                    ScheduleStop::query()->insertOrIgnore($stopChunk);
                }
            }

            return null;
        });

        if ($generationError !== null) {
            $this->error($generationError);

            return self::FAILURE;
        }

        $this->info("Jadwal dibuat untuk {$days} hari.");

        return self::SUCCESS;
    }
}
