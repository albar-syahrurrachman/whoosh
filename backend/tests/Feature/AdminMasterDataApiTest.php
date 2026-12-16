<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\Station;
use App\Models\Train;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AdminMasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_admin_master_routes_require_authentication(): void
    {
        $this->getJson('/api/admin/stations')
            ->assertUnauthorized()
            ->assertJsonStructure(['success', 'message', 'errors']);
        $this->getJson('/api/admin/trains')->assertUnauthorized();
        $this->getJson('/api/admin/fares')->assertUnauthorized();
        $this->getJson('/api/admin/schedules')->assertUnauthorized();
    }

    public function test_customer_cannot_access_admin_master_routes(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/admin/stations')
            ->assertForbidden()
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_super_admin_can_access_admin_master_routes(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->role = User::ROLE_SUPER_ADMIN;
        $superAdmin->save();

        $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/admin/stations')
            ->assertOk();
    }

    public function test_stations_can_be_created_listed_updated_and_deactivated(): void
    {
        $this->signInAsAdmin();

        $created = $this->postJson('/api/admin/stations', [
            'code' => 'BDG',
            'name' => 'Bandung',
            'city' => 'Bandung',
            'line_order' => 5,
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'BDG');

        $stationId = $created->json('data.id');

        $this->getJson('/api/admin/stations?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonCount(1, 'data.items');

        $this->getJson('/api/admin/stations/'.$stationId)
            ->assertOk()
            ->assertJsonPath('data.id', $stationId);

        $this->patchJson('/api/admin/stations/'.$stationId, [
            'name' => 'Bandung Kota',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Bandung Kota');

        $this->patchJson('/api/admin/stations/'.$stationId.'/status', [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_station_code_and_order_cannot_change_when_used_by_a_schedule(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->signInAsAdmin();

        $station = Station::where('code', 'HLM')->firstOrFail();
        $schedule = Schedule::create([
            'train_id' => Train::query()->value('id'),
            'trip_code' => 'STATION-LOCK-TEST',
            'service_date' => '2030-01-01',
            'status' => 'scheduled',
        ]);
        $schedule->stops()->create([
            'station_id' => $station->id,
            'stop_order' => 1,
        ]);

        $this->patchJson('/api/admin/stations/'.$station->id, [
            'code' => 'HALIM-NEW',
            'line_order' => 9,
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors']);

        $this->assertSame('HLM', $station->fresh()->code);
        $this->assertSame(1, $station->fresh()->line_order);
    }

    public function test_station_validation_rejects_duplicate_code_and_invalid_order(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->signInAsAdmin();

        $this->postJson('/api/admin/stations', [
            'code' => 'HLM',
            'name' => 'Duplicate',
            'city' => 'Jakarta',
            'line_order' => 0,
        ])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors' => ['code', 'line_order']]);
    }

    public function test_train_detail_includes_coaches_and_automatically_created_seat_counts(): void
    {
        $this->signInAsAdmin();

        $createdTrain = $this->postJson('/api/admin/trains', [
            'code' => 'TEST-TRAIN',
            'name' => 'Test Express',
        ])->assertCreated()
            ->assertJsonPath('data.is_active', true);
        $trainId = $createdTrain->json('data.id');

        $this->postJson('/api/admin/trains/'.$trainId.'/coaches', [
            'coach_number' => 'C1',
            'class' => 'business',
            'rows' => 2,
        ])->assertCreated()
            ->assertJsonPath('data.seats_count', 8);

        $this->getJson('/api/admin/trains/'.$trainId)
            ->assertOk()
            ->assertJsonPath('data.coaches.0.coach_number', 'C1')
            ->assertJsonPath('data.coaches.0.seats_count', 8);

        $this->patchJson('/api/admin/trains/'.$trainId, [
            'name' => 'Test Express Updated',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Test Express Updated');

        $this->patchJson('/api/admin/trains/'.$trainId.'/status', [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_coach_validation_rejects_invalid_class_and_duplicate_number(): void
    {
        $this->signInAsAdmin();
        $train = Train::create(['code' => 'VALIDATION-TRAIN', 'name' => 'Validation Train']);

        $this->postJson('/api/admin/trains/'.$train->id.'/coaches', [
            'coach_number' => 'C1',
            'class' => 'economy',
            'rows' => 2,
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['class']]);

        $this->postJson('/api/admin/trains/'.$train->id.'/coaches', [
            'coach_number' => 'C1',
            'class' => 'business',
            'rows' => 2,
        ])->assertCreated();

        $this->postJson('/api/admin/trains/'.$train->id.'/coaches', [
            'coach_number' => 'C1',
            'class' => 'business',
            'rows' => 2,
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['coach_number']]);
    }

    public function test_fares_can_be_added_listed_updated_and_validated(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->signInAsAdmin();

        $station = $this->postJson('/api/admin/stations', [
            'code' => 'BDG',
            'name' => 'Bandung',
            'city' => 'Bandung',
            'line_order' => 5,
        ])->assertCreated();
        $origin = Station::where('code', 'HLM')->firstOrFail();

        $fare = $this->postJson('/api/admin/fares', [
            'origin_station_id' => $origin->id,
            'destination_station_id' => $station->json('data.id'),
            'class' => 'first',
            'price' => 200000,
        ])->assertCreated()
            ->assertJsonPath('data.price', 200000);
        $fareId = $fare->json('data.id');

        $this->patchJson('/api/admin/fares/'.$fareId, [
            'price' => 250000,
        ])->assertOk()
            ->assertJsonPath('data.price', 250000);

        $this->getJson('/api/admin/fares?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonCount(1, 'data.items');

        $this->postJson('/api/admin/fares', [
            'origin_station_id' => $origin->id,
            'destination_station_id' => $station->json('data.id'),
            'class' => 'first',
            'price' => 200000,
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['class']]);

        $this->patchJson('/api/admin/fares/'.$fareId, [
            'price' => 0,
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['price']]);
    }

    public function test_schedules_can_be_filtered_viewed_cancelled_and_reactivated(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->signInAsAdmin();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T05:00:00+07:00'));

        $train = Train::where('code', 'WHOOSH-001')->firstOrFail();
        $origin = Station::where('code', 'HLM')->firstOrFail();
        $destination = Station::where('code', 'KAW')->firstOrFail();
        $schedule = Schedule::create([
            'train_id' => $train->id,
            'trip_code' => 'ADMIN-SCHEDULE-TEST',
            'service_date' => '2030-01-01',
            'status' => 'scheduled',
        ]);
        $schedule->stops()->create([
            'station_id' => $origin->id,
            'stop_order' => 1,
            'departure_at' => CarbonImmutable::parse('2030-01-01T08:00:00+07:00')->utc(),
        ]);
        $schedule->stops()->create([
            'station_id' => $destination->id,
            'stop_order' => 2,
            'arrival_at' => CarbonImmutable::parse('2030-01-01T08:20:00+07:00')->utc(),
        ]);

        $this->getJson('/api/admin/schedules?date=2030-01-01&train_id='.$train->id.'&status=scheduled')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.trip_code', 'ADMIN-SCHEDULE-TEST');

        $this->getJson('/api/admin/schedules/'.$schedule->id)
            ->assertOk()
            ->assertJsonPath('data.stops.0.station.code', 'HLM')
            ->assertJsonPath('data.stops.1.station.code', 'KAW');

        $this->patchJson('/api/admin/schedules/'.$schedule->id.'/status', [
            'status' => 'cancelled',
        ])->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->patchJson('/api/admin/schedules/'.$schedule->id.'/status', [
            'status' => 'scheduled',
        ])->assertOk()
            ->assertJsonPath('data.status', 'scheduled');

        $this->patchJson('/api/admin/schedules/'.$schedule->id.'/status', [
            'status' => 'unknown',
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['status']]);
    }

    public function test_departed_schedules_cannot_be_cancelled_or_reactivated(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->signInAsAdmin();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T10:00:00+07:00'));

        $train = Train::where('code', 'WHOOSH-001')->firstOrFail();
        $origin = Station::where('code', 'HLM')->firstOrFail();
        $destination = Station::where('code', 'KAW')->firstOrFail();

        foreach ([
            ['trip_code' => 'DEPARTED-SCHEDULED', 'status' => 'scheduled', 'target' => 'cancelled'],
            ['trip_code' => 'DEPARTED-CANCELLED', 'status' => 'cancelled', 'target' => 'scheduled'],
        ] as $definition) {
            $schedule = Schedule::create([
                'train_id' => $train->id,
                'trip_code' => $definition['trip_code'],
                'service_date' => '2030-01-01',
                'status' => $definition['status'],
            ]);
            $schedule->stops()->create([
                'station_id' => $origin->id,
                'stop_order' => 1,
                'departure_at' => CarbonImmutable::parse('2030-01-01T09:00:00+07:00')->utc(),
            ]);
            $schedule->stops()->create([
                'station_id' => $destination->id,
                'stop_order' => 2,
                'arrival_at' => CarbonImmutable::parse('2030-01-01T09:20:00+07:00')->utc(),
            ]);

            $this->patchJson('/api/admin/schedules/'.$schedule->id.'/status', [
                'status' => $definition['target'],
            ])->assertStatus(409)
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message', 'errors']);

            $this->assertSame($definition['status'], $schedule->fresh()->status);
        }
    }

    public function test_schedule_generator_skips_inactive_trains_without_failing(): void
    {
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:00:00+07:00'));
        Train::where('code', 'WHOOSH-003')->update(['is_active' => false]);

        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));
        $this->assertSame(22, Schedule::count());
    }

    public function test_schedule_generator_succeeds_when_all_trains_are_inactive(): void
    {
        $this->seed(MasterDataSeeder::class);
        Train::query()->update(['is_active' => false]);

        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));
        $this->assertSame(0, Schedule::count());
    }

    public function test_schedule_generator_rotation_is_stable_when_a_train_is_inactive(): void
    {
        $this->seed(MasterDataSeeder::class);
        Train::where('code', 'WHOOSH-001')->update(['is_active' => false]);

        $this->assertSame(0, Artisan::call('schedules:generate', ['--days' => 1]));
        $this->assertEqualsCanonicalizing([
            'WHOOSH-002-OUT-0700',
            'WHOOSH-002-IN-0900',
            'WHOOSH-002-OUT-1100',
            'WHOOSH-002-IN-1300',
            'WHOOSH-002-OUT-1500',
            'WHOOSH-002-IN-1700',
            'WHOOSH-002-OUT-1900',
            'WHOOSH-003-IN-0600',
            'WHOOSH-003-OUT-0800',
            'WHOOSH-003-IN-1000',
            'WHOOSH-003-OUT-1200',
            'WHOOSH-003-IN-1400',
            'WHOOSH-003-OUT-1600',
            'WHOOSH-003-IN-1800',
            'WHOOSH-003-OUT-2000',
            'WHOOSH-004-IN-0700',
            'WHOOSH-004-OUT-0900',
            'WHOOSH-004-IN-1100',
            'WHOOSH-004-OUT-1300',
            'WHOOSH-004-IN-1500',
            'WHOOSH-004-OUT-1700',
            'WHOOSH-004-IN-1900',
        ], Schedule::pluck('trip_code')->all());
    }

    public function test_schedule_generator_stops_and_names_inactive_stations(): void
    {
        $this->seed(MasterDataSeeder::class);
        Station::where('code', 'KAW')->update(['is_active' => false]);

        $this->assertSame(1, Artisan::call('schedules:generate', ['--days' => 1]));
        $this->assertStringContainsString('Karawang', Artisan::output());
        $this->assertSame(0, Schedule::count());
    }

    private function signInAsAdmin(): void
    {
        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        $this->actingAs($admin, 'sanctum');
    }
}
