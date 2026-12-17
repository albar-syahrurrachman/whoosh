<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Coach;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:00:00+07:00'));
        Artisan::call('schedules:generate', ['--days' => 1]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_booking_prices_are_server_calculated_and_passenger_identity_is_encrypted_and_masked(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];

        $response = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]));

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.schedule_id', $schedule->id)
            ->assertJsonPath('data.class', Coach::CLASS_FIRST)
            ->assertJsonPath('data.total_price', 200000)
            ->assertJsonPath('data.status', Booking::STATUS_PENDING_PAYMENT)
            ->assertJsonPath('data.expires_at', '2030-01-01T01:15:00+07:00')
            ->assertJsonPath('data.passengers.0.name', 'Rina Susanti')
            ->assertJsonPath('data.passengers.0.identity_type', 'ktp')
            ->assertJsonPath('data.passengers.0.identity_number', '************0001');

        $passenger = BookingPassenger::query()->firstOrFail();
        $this->assertNotSame('Rina Susanti', $passenger->getRawOriginal('name'));
        $this->assertSame('ktp', $passenger->getRawOriginal('identity_type'));
        $this->assertNotSame('3175010101900001', $passenger->getRawOriginal('identity_number'));
    }

    public function test_same_seat_can_be_booked_on_non_overlapping_segments(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];

        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'non-overlap-a'))
            ->assertCreated();
        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'KAW', 'PDL', 'non-overlap-b'))
            ->assertCreated();

        $this->assertSame(2, Booking::count());
    }

    public function test_overlapping_segments_reject_a_held_seat_and_show_it_as_held(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];

        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'PDL', 'overlap-a'))
            ->assertCreated();

        $this->getJson("/api/schedules/{$schedule->id}/seats?origin=KAW&destination=TGL")
            ->assertOk()
            ->assertJsonPath('data.coaches.1.seats.0.status', 'held');

        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'KAW', 'TGL', 'overlap-b'))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kursi sudah ditahan atau dibayar untuk segmen tersebut.')
            ->assertJsonPath('errors.code', 'seat_taken')
            ->assertJsonStructure(['success', 'message', 'errors' => ['code']]);
    }

    public function test_expired_reservation_is_available_without_a_cron_job(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        $created = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'expiry-a'))
            ->assertCreated();
        $code = $created->json('data.code');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:16:00+07:00'));

        $this->getJson('/api/bookings/'.$code)
            ->assertOk()
            ->assertJsonPath('data.status', Booking::STATUS_EXPIRED);
        $this->getJson("/api/schedules/{$schedule->id}/seats?origin=HLM&destination=KAW")
            ->assertOk()
            ->assertJsonPath('data.coaches.1.seats.0.status', 'available');
        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'expiry-b'))
            ->assertCreated();

        $this->assertSame(2, Booking::count());
    }

    public function test_booking_allows_at_most_four_passengers_and_two_active_pending_bookings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');
        $schedule = $this->outboundSchedule();
        $seats = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 5);

        $this->postJson('/api/bookings', $this->payload($schedule, $seats, 'HLM', 'KAW', 'too-many'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passengers');

        $this->postJson('/api/bookings', $this->payload($schedule, [$seats[0]], 'HLM', 'KAW', 'pending-a'))
            ->assertCreated();
        $this->postJson('/api/bookings', $this->payload($schedule, [$seats[1]], 'HLM', 'KAW', 'pending-b'))
            ->assertCreated();
        $this->postJson('/api/bookings', $this->payload($schedule, [$seats[2]], 'HLM', 'KAW', 'pending-c'))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Maksimal dua booking pending_payment aktif diperbolehkan.')
            ->assertJsonPath('errors.code', 'pending_limit');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:16:00+07:00'));

        $this->postJson('/api/bookings', $this->payload($schedule, [$seats[2]], 'HLM', 'KAW', 'pending-d'))
            ->assertCreated();
    }

    public function test_customer_cannot_book_a_seat_from_another_train(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $otherTrainSeatId = $this->seatIds('WHOOSH-002', Coach::CLASS_FIRST, 1)[0];

        $this->postJson('/api/bookings', $this->payload($schedule, [$otherTrainSeatId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passengers.0.seat_id');
    }

    public function test_a_booking_rejects_duplicate_seats_and_seats_from_a_different_class(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $firstClassSeats = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 2);

        $this->postJson('/api/bookings', $this->payload(
            $schedule,
            [$firstClassSeats[0], $firstClassSeats[0]],
        ))->assertUnprocessable()
            ->assertJsonValidationErrors('passengers.1.seat_id');

        $businessSeatId = $this->seatIds('WHOOSH-001', Coach::CLASS_BUSINESS, 1)[0];
        $this->postJson('/api/bookings', $this->payload($schedule, [$businessSeatId], 'HLM', 'KAW', 'wrong-class'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passengers.0.seat_id');
    }

    public function test_booking_closes_thirty_minutes_before_departure(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T05:30:00+07:00'));

        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Booking ditutup 30 menit sebelum keberangkatan.')
            ->assertJsonPath('errors.code', 'booking_closed');
        $this->assertSame(0, Booking::count());
    }

    public function test_customer_can_cancel_a_pending_booking_and_release_its_seat(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        $response = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]))
            ->assertCreated();
        $code = $response->json('data.code');

        $this->postJson('/api/bookings/'.$code.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', Booking::STATUS_CANCELLED);
        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'after-cancel'))
            ->assertCreated();
    }

    public function test_booking_idempotency_and_customer_ownership_are_enforced(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner, 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        $payload = $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'same-request');

        $first = $this->postJson('/api/bookings', $payload)->assertCreated();
        $code = $first->json('data.code');
        $this->postJson('/api/bookings', $payload)
            ->assertOk()
            ->assertJsonPath('data.code', $code);
        $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
        $this->getJson('/api/bookings/'.$code)->assertOk();
        $this->assertSame(1, Booking::count());

        $otherCustomer = User::factory()->create();
        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/bookings/'.$code)
            ->assertNotFound();
        $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_only_customers_can_use_booking_routes_and_paid_bookings_cannot_be_cancelled(): void
    {
        $this->getJson('/api/bookings')->assertUnauthorized();

        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/bookings')
            ->assertForbidden();

        $customer = User::factory()->create();
        $this->actingAs($customer, 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        $response = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]))
            ->assertCreated();
        $booking = Booking::query()->where('code', $response->json('data.code'))->firstOrFail();
        $booking->status = Booking::STATUS_PAID;
        $booking->save();

        $this->postJson('/api/bookings/'.$booking->code.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Booking tidak dapat dibatalkan.')
            ->assertJsonPath('errors.code', 'booking_not_cancellable');
        $this->assertSame(Booking::STATUS_PAID, $booking->fresh()->status);
    }

    public function test_admin_cancelling_a_schedule_cancels_pending_bookings_but_rejects_paid_bookings(): void
    {
        $schedule = $this->outboundSchedule();
        $customer = User::factory()->create();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];
        $this->actingAs($customer, 'sanctum');
        $response = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]))
            ->assertCreated();
        $booking = Booking::query()->where('code', $response->json('data.code'))->firstOrFail();

        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/admin/schedules/'.$schedule->id.'/status', ['status' => 'cancelled'])
            ->assertOk();
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);

        $otherSchedule = Schedule::query()
            ->where('trip_code', 'WHOOSH-002-OUT-0700')
            ->firstOrFail();
        $otherSeatId = $this->seatIds('WHOOSH-002', Coach::CLASS_FIRST, 1)[0];
        $this->actingAs($customer, 'sanctum');
        $paidResponse = $this->postJson('/api/bookings', $this->payload($otherSchedule, [$otherSeatId], 'HLM', 'KAW', 'paid-booking'))
            ->assertCreated();
        $paidBooking = Booking::query()->where('code', $paidResponse->json('data.code'))->firstOrFail();
        $paidBooking->status = Booking::STATUS_PAID;
        $paidBooking->save();

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/admin/schedules/'.$otherSchedule->id.'/status', ['status' => 'cancelled'])
            ->assertStatus(409);
        $this->assertSame('scheduled', $otherSchedule->fresh()->status);
        $this->assertSame(Booking::STATUS_PAID, $paidBooking->fresh()->status);
    }

    public function test_seat_map_and_booking_reject_inactive_train_and_stations(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer, 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];

        $schedule->train->update(['is_active' => false]);
        $this->getJson("/api/schedules/{$schedule->id}/seats?origin=HLM&destination=KAW")
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'schedule_unavailable');
        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId]))
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'schedule_unavailable');

        $schedule->train->update(['is_active' => true]);
        $station = $schedule->stops()->whereHas('station', fn ($query) => $query->where('code', 'KAW'))->firstOrFail()->station;
        $station->update(['is_active' => false]);
        $this->getJson("/api/schedules/{$schedule->id}/seats?origin=HLM&destination=KAW")
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'schedule_unavailable');
        $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'inactive-station'))
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'schedule_unavailable');
    }

    public function test_seat_map_rejects_a_closed_schedule(): void
    {
        $schedule = $this->outboundSchedule();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T05:30:00+07:00'));

        $this->getJson("/api/schedules/{$schedule->id}/seats?origin=HLM&destination=KAW")
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'booking_closed');
    }

    public function test_identity_type_number_format_and_uniqueness_are_validated(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seats = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 2);
        $payload = $this->payload($schedule, $seats);
        $payload['passengers'][0]['identity_type'] = 'sim';
        $payload['passengers'][1]['identity_type'] = 'ktp';
        $payload['passengers'][1]['identity_number'] = '123';

        $this->postJson('/api/bookings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'passengers.0.identity_type',
                'passengers.1.identity_number',
            ]);

        $payload = $this->payload($schedule, $seats);
        $payload['passengers'][1]['identity_number'] = $payload['passengers'][0]['identity_number'];
        $this->postJson('/api/bookings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passengers.1.identity_number');

        $payload = $this->payload($schedule, $seats);
        $payload['passengers'][0]['identity_type'] = 'passport';
        $payload['passengers'][0]['identity_number'] = 'A12-34';
        $payload['passengers'][1]['identity_type'] = 'passport';
        $payload['passengers'][1]['identity_number'] = 'B123456';
        $this->postJson('/api/bookings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passengers.0.identity_number');

        $payload = $this->payload($schedule, $seats);
        $payload['passengers'][0]['identity_type'] = 'passport';
        $payload['passengers'][0]['identity_number'] = 'A123456';
        $payload['passengers'][1]['identity_type'] = 'passport';
        $payload['passengers'][1]['identity_number'] = 'B123456';
        $this->postJson('/api/bookings', $payload)->assertCreated();
    }

    public function test_cancelled_and_expired_bookings_cannot_be_cancelled_again(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $schedule = $this->outboundSchedule();
        $seatId = $this->seatIds('WHOOSH-001', Coach::CLASS_FIRST, 1)[0];

        $cancelled = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'cancelled'))
            ->assertCreated()
            ->json('data.code');
        $this->postJson('/api/bookings/'.$cancelled.'/cancel')->assertOk();
        $this->postJson('/api/bookings/'.$cancelled.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'booking_not_cancellable');

        $expired = $this->postJson('/api/bookings', $this->payload($schedule, [$seatId], 'HLM', 'KAW', 'expired'))
            ->assertCreated()
            ->json('data.code');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:16:00+07:00'));
        $this->postJson('/api/bookings/'.$expired.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'booking_not_cancellable');
    }

    private function outboundSchedule(): Schedule
    {
        return Schedule::query()
            ->where('trip_code', 'WHOOSH-001-OUT-0600')
            ->firstOrFail();
    }

    /**
     * @return list<int>
     */
    private function seatIds(string $trainCode, string $class, int $count): array
    {
        return Seat::query()
            ->whereHas('coach', fn ($query) => $query
                ->where('class', $class)
                ->whereHas('train', fn ($query) => $query->where('code', $trainCode)))
            ->orderBy('id')
            ->limit($count)
            ->pluck('id')
            ->all();
    }

    /**
     * @param  list<int>  $seatIds
     * @return array<string, mixed>
     */
    private function payload(
        Schedule $schedule,
        array $seatIds,
        string $origin = 'HLM',
        string $destination = 'KAW',
        string $requestId = 'booking-request',
    ): array {
        return [
            'schedule_id' => $schedule->id,
            'origin' => $origin,
            'destination' => $destination,
            'class' => Coach::CLASS_FIRST,
            'client_request_id' => $requestId,
            'passengers' => array_map(
                fn (int $seatId, int $index): array => [
                    'seat_id' => $seatId,
                    'name' => $index === 0 ? 'Rina Susanti' : 'Penumpang '.$index,
                    'identity_type' => 'ktp',
                    'identity_number' => '3175010101900001',
                ],
                $seatIds,
                array_keys($seatIds),
            ),
        ];
    }
}
