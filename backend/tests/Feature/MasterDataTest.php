<?php

namespace Tests\Feature;

use App\Models\Coach;
use App\Models\Fare;
use App\Models\Schedule;
use App\Models\ScheduleStop;
use App\Models\Seat;
use App\Models\Station;
use App\Models\Train;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_master_data_seeder_is_idempotent_and_does_not_create_users(): void
    {
        $this->seed(MasterDataSeeder::class);
        $station = Station::where('code', 'HLM')->firstOrFail();
        $station->name = 'Preserved Station Name';
        $station->save();
        $train = Train::where('code', 'WHOOSH-001')->firstOrFail();
        $train->name = 'Preserved Train Name';
        $train->save();
        $fare = Fare::firstOrFail();
        $fare->price = 123456;
        $fare->save();

        $this->seed(MasterDataSeeder::class);

        $this->assertSame(4, Station::count());
        $this->assertSame(4, Train::count());
        $this->assertSame(12, Coach::count());
        $this->assertSame(288, Seat::count());
        $this->assertSame(36, Fare::count());
        $this->assertSame('Preserved Station Name', $station->fresh()->name);
        $this->assertSame('Preserved Train Name', $train->fresh()->name);
        $this->assertSame(123456, $fare->fresh()->price);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_schedule_generator_is_idempotent(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:00:00+07:00'));

        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 2]));
        $schedule = Schedule::where('trip_code', 'WHOOSH-001-OUT-0600')
            ->whereDate('service_date', '2030-01-01')
            ->firstOrFail();
        $schedule->status = 'cancelled';
        $schedule->save();
        $stop = $schedule->stops()->whereNotNull('departure_at')->firstOrFail();
        $stop->departure_at = CarbonImmutable::parse('2030-01-01T06:10:00+07:00');
        $stop->save();
        $preservedDeparture = $stop->fresh()->departure_at->utc()->format('Y-m-d H:i:s');

        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 2]));

        $this->assertSame(60, Schedule::count());
        $this->assertSame(240, ScheduleStop::count());
        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->assertSame($preservedDeparture, $stop->fresh()->departure_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_stations_endpoint_returns_active_stations_in_line_order(): void
    {
        $this->seed(MasterDataSeeder::class);

        $this->getJson('/api/stations')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    ['code', 'name', 'city', 'line_order'],
                ],
            ])
            ->assertJsonPath('data.0.code', 'HLM')
            ->assertJsonPath('data.3.code', 'TGL');
    }

    public function test_search_respects_stop_order_for_both_directions(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:00:00+07:00'));
        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));

        $this->getJson('/api/schedules/search?origin=HLM&destination=TGL&date=2030-01-01')
            ->assertOk()
            ->assertJsonPath('data.0.schedule_id', Schedule::query()
                ->where('trip_code', 'WHOOSH-001-OUT-0600')
                ->value('id'))
            ->assertJsonPath('data.0.trip_code', 'WHOOSH-001-OUT-0600')
            ->assertJsonPath('data.0.duration_minutes', 60)
            ->assertJsonPath('data.0.departure_at', '2030-01-01T06:00:00+07:00')
            ->assertJsonPath('data.0.fares.0.class', Coach::CLASS_FIRST)
            ->assertJsonPath('data.0.fares.0.price', 600000)
            ->assertJsonPath('data.0.fares.1.class', Coach::CLASS_BUSINESS)
            ->assertJsonPath('data.0.fares.1.price', 450000)
            ->assertJsonPath('data.0.fares.2.class', Coach::CLASS_PREMIUM_ECONOMY)
            ->assertJsonPath('data.0.fares.2.price', 300000);

        $this->getJson('/api/schedules/search?origin=TGL&destination=HLM&date=2030-01-01')
            ->assertOk()
            ->assertJsonPath('data.0.trip_code', 'WHOOSH-003-IN-0600')
            ->assertJsonPath('data.0.departure_at', '2030-01-01T06:00:00+07:00');

        $this->getJson('/api/schedules/search?origin=HLM&destination=KAW&date=2030-01-01')
            ->assertOk()
            ->assertJsonPath('data.0.fares.0.price', 200000)
            ->assertJsonPath('data.0.fares.1.price', 150000)
            ->assertJsonPath('data.0.fares.2.price', 100000);
    }

    public function test_search_validation_rejects_unknown_stations_same_station_and_bad_date(): void
    {
        $this->getJson('/api/schedules/search?origin=UNKNOWN&destination=TGL&date=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['origin', 'date']);

        $this->seed(MasterDataSeeder::class);

        $this->getJson('/api/schedules/search?origin=HLM&destination=HLM&date=2030-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('destination');
    }

    public function test_search_uses_jakarta_calendar_day_across_utc_midnight(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T22:00:00+07:00'));

        $schedule = Schedule::create([
            'train_id' => Train::query()->value('id'),
            'trip_code' => 'MIDNIGHT-TEST',
            'service_date' => '2030-01-02',
            'status' => 'scheduled',
        ]);
        $departure = CarbonImmutable::parse('2030-01-02T00:15:00+07:00');
        $arrival = CarbonImmutable::parse('2030-01-02T00:35:00+07:00');
        $origin = Station::where('code', 'HLM')->firstOrFail();
        $destination = Station::where('code', 'KAW')->firstOrFail();

        $schedule->stops()->create([
            'station_id' => $origin->id,
            'stop_order' => 1,
            'departure_at' => $departure->utc(),
        ]);
        $schedule->stops()->create([
            'station_id' => $destination->id,
            'stop_order' => 2,
            'arrival_at' => $arrival->utc(),
        ]);

        $this->getJson('/api/schedules/search?origin=HLM&destination=KAW&date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('data.0.departure_at', '2030-01-02T00:15:00+07:00')
            ->assertJsonPath('data.0.arrival_at', '2030-01-02T00:35:00+07:00');
    }

    public function test_search_does_not_return_departed_schedules(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T08:00:00+07:00'));
        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));

        $this->getJson('/api/schedules/search?origin=HLM&destination=TGL&date=2030-01-01')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.trip_code', 'WHOOSH-004-OUT-0900');
    }

    public function test_generator_provides_hourly_departures_and_keeps_each_train_at_its_last_station(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:00:00+07:00'));
        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));

        $schedules = Schedule::query()->with('stops')->get();
        $this->assertCount(30, $schedules);
        $expectedDepartures = array_map(
            static fn (int $hour): string => sprintf('%02d:00', $hour),
            range(6, 20),
        );

        foreach (['OUT', 'IN'] as $direction) {
            $departures = $schedules
                ->filter(fn (Schedule $schedule): bool => str_contains($schedule->trip_code, '-'.$direction.'-'))
                ->map(fn (Schedule $schedule): string => $schedule->stops->first()->departure_at
                    ->setTimezone('Asia/Jakarta')
                    ->format('H:i'))
                ->sort()
                ->values()
                ->all();

            $this->assertSame($expectedDepartures, $departures);
        }

        $trainsById = Train::query()->get()->keyBy('id');
        $stationsById = Station::query()->get()->keyBy('id');

        $this->assertCount(4, $schedules->groupBy('train_id'));

        foreach ($schedules->groupBy('train_id') as $trainId => $trainSchedules) {
            $train = $trainsById->get($trainId);
            $orderedSchedules = $trainSchedules
                ->sortBy(fn (Schedule $schedule): string => $schedule->stops->first()->departure_at->toISOString())
                ->values();

            $expectedTripCount = in_array($train->code, ['WHOOSH-001', 'WHOOSH-003'], true) ? 8 : 7;
            $this->assertCount($expectedTripCount, $orderedSchedules);
            $startHour = in_array($train->code, ['WHOOSH-001', 'WHOOSH-003'], true) ? 6 : 7;
            $startStationCode = in_array($train->code, ['WHOOSH-001', 'WHOOSH-002'], true) ? 'HLM' : 'TGL';
            $expectedTrainDepartures = array_map(
                static fn (int $hour): string => sprintf('%02d:00', $hour),
                range($startHour, 20, 2),
            );
            $trainDepartures = $orderedSchedules
                ->map(fn (Schedule $schedule): string => $schedule->stops->first()->departure_at
                    ->setTimezone('Asia/Jakarta')
                    ->format('H:i'))
                ->all();

            $this->assertSame($expectedTrainDepartures, $trainDepartures);
            $this->assertSame(
                $startStationCode,
                $stationsById->get($orderedSchedules->first()->stops->first()->station_id)->code,
            );

            for ($index = 0; $index < $orderedSchedules->count() - 1; $index++) {
                $currentStops = $orderedSchedules[$index]->stops;
                $nextStops = $orderedSchedules[$index + 1]->stops;
                $lastStop = $currentStops->last();
                $nextOrigin = $nextStops->first();

                $this->assertSame($lastStop->station_id, $nextOrigin->station_id);
                $this->assertLessThanOrEqual(
                    $nextOrigin->departure_at->getTimestamp(),
                    $lastStop->arrival_at->getTimestamp(),
                );
                $this->assertGreaterThanOrEqual(
                    60 * 60,
                    $nextOrigin->departure_at->getTimestamp() - $lastStop->arrival_at->getTimestamp(),
                );
            }
        }
    }

    public function test_search_includes_a_trip_with_yesterdays_service_date_departing_after_midnight(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-02T00:30:00+07:00'));

        $schedule = Schedule::create([
            'train_id' => Train::where('code', 'WHOOSH-001')->value('id'),
            'trip_code' => 'PREVIOUS-SERVICE-DATE',
            'service_date' => '2030-01-01',
            'status' => 'scheduled',
        ]);
        $origin = Station::where('code', 'KAW')->firstOrFail();
        $destination = Station::where('code', 'PDL')->firstOrFail();

        $schedule->stops()->create([
            'station_id' => $origin->id,
            'stop_order' => 2,
            'departure_at' => CarbonImmutable::parse('2030-01-02T00:45:00+07:00')->utc(),
        ]);
        $schedule->stops()->create([
            'station_id' => $destination->id,
            'stop_order' => 3,
            'arrival_at' => CarbonImmutable::parse('2030-01-02T01:10:00+07:00')->utc(),
        ]);

        $this->getJson('/api/schedules/search?origin=KAW&destination=PDL&date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('data.0.trip_code', 'PREVIOUS-SERVICE-DATE')
            ->assertJsonPath('data.0.departure_at', '2030-01-02T00:45:00+07:00')
            ->assertJsonPath('data.0.arrival_at', '2030-01-02T01:10:00+07:00');
    }

    public function test_station_list_is_rate_limited_per_ip(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/stations')->assertOk();
        }

        $this->getJson('/api/stations')
            ->assertTooManyRequests()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak permintaan. Silakan coba kembali nanti.')
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_schedule_search_is_rate_limited_per_ip(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson('/api/schedules/search?origin=HLM&destination=TGL&date=2030-01-01')
                ->assertUnprocessable();
        }

        $this->getJson('/api/schedules/search?origin=HLM&destination=TGL&date=2030-01-01')
            ->assertTooManyRequests()
            ->assertJsonStructure(['success', 'message', 'errors']);
    }
}
