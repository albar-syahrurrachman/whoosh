<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Coach;
use App\Models\Payment;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketSigner;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PaymentTicketApiTest extends TestCase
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

    public function test_pay_is_idempotent_and_uses_server_amount_with_dummy_code(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner, 'sanctum');
        $code = $this->createBooking('pay-double');

        $first = $this->postJson('/api/bookings/'.$code.'/pay', [
            'method' => 'virtual_account',
        ])->assertCreated()
            ->assertJsonPath('data.provider', 'simulator')
            ->assertJsonPath('data.method', 'virtual_account')
            ->assertJsonPath('data.amount', 200000)
            ->assertJsonPath('data.status', Payment::STATUS_PENDING);
        $this->assertStringStartsWith('SIMULASI-VA-', $first->json('data.payment_code'));

        $this->postJson('/api/bookings/'.$code.'/pay', [
            'method' => 'virtual_account',
        ])->assertOk()
            ->assertJsonPath('data.payment_code', $first->json('data.payment_code'));
        $this->assertSame(1, Payment::count());

        $changed = $this->postJson('/api/bookings/'.$code.'/pay', [
            'method' => 'qris',
        ])->assertOk()
            ->assertJsonPath('data.method', 'qris');
        $this->assertStringStartsWith('SIMULASI-QRIS-', $changed->json('data.payment_code'));
        $this->assertNotSame($first->json('data.payment_code'), $changed->json('data.payment_code'));
        $this->assertSame(1, Payment::count());
    }

    public function test_simulate_is_idempotent_marks_paid_and_creates_signed_tickets(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $code = $this->createBooking('simulate-double');
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'qris'])->assertCreated();

        $this->postJson('/api/bookings/'.$code.'/payment/simulate')
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_PAID);
        $this->postJson('/api/bookings/'.$code.'/payment/simulate')
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_PAID);

        $this->assertSame(1, Payment::count());
        $this->assertSame(Booking::STATUS_PAID, Booking::where('code', $code)->value('status'));
        $this->assertSame(1, Ticket::count());

        $response = $this->getJson('/api/bookings/'.$code.'/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.status', Ticket::STATUS_ISSUED)
            ->assertJsonPath('data.0.passenger_name', 'Rina Susanti')
            ->assertJsonPath('data.0.booking_code', $code)
            ->assertJsonPath('data.0.class', Coach::CLASS_FIRST)
            ->assertJsonPath('data.0.trip_code', 'WHOOSH-001-OUT-0600')
            ->assertJsonPath('data.0.train_name', 'Whoosh Arunika')
            ->assertJsonPath('data.0.origin.code', 'HLM')
            ->assertJsonPath('data.0.destination.code', 'KAW')
            ->assertJsonPath('data.0.origin.departure_at', '2030-01-01T06:00:00+07:00')
            ->assertJsonPath('data.0.destination.arrival_at', '2030-01-01T06:20:00+07:00')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'code',
                    'qr_payload',
                    'seat',
                    'passenger_name',
                    'booking_code',
                    'class',
                    'trip_code',
                    'train_name',
                    'origin',
                    'destination',
                ]],
            ]);
        $payload = app(TicketSigner::class)->verify($response->json('data.0.qr_payload'));
        $this->assertIsArray($payload);
        $this->assertArrayNotHasKey('name', $payload);
        $this->assertArrayNotHasKey('identity_type', $payload);
        $this->assertArrayNotHasKey('identity_number', $payload);
        $this->assertSame('Rina Susanti', $payload['passenger_name']);
        $this->assertSame($code, $payload['booking_code']);
        $this->assertSame(Coach::CLASS_FIRST, $payload['class']);
        $this->assertSame('WHOOSH-001-OUT-0600', $payload['trip_code']);
        $this->assertSame('Whoosh Arunika', $payload['train_name']);
        $this->assertSame('HLM', $payload['origin_code']);
        $this->assertSame('KAW', $payload['destination_code']);
    }

    public function test_booking_ownership_is_enforced_for_pay_and_tickets(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner, 'sanctum');
        $code = $this->createBooking('ownership');
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'ewallet'])->assertCreated();
        $this->postJson('/api/bookings/'.$code.'/payment/simulate')->assertOk();

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')
            ->postJson('/api/bookings/'.$code.'/pay', ['method' => 'qris'])
            ->assertNotFound();
        $this->getJson('/api/bookings/'.$code.'/tickets')->assertNotFound();
    }

    public function test_expired_booking_cannot_be_paid_or_simulated(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $code = $this->createBooking('expired-payment');
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'virtual_account'])->assertCreated();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T01:16:00+07:00'));

        $this->postJson('/api/bookings/'.$code.'/payment/simulate')
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'payment_expired');

        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'qris'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'payment_expired');
    }

    public function test_cancelled_booking_cannot_get_payment_instructions(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $code = $this->createBooking('cancelled-payment');
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'virtual_account'])->assertCreated();
        $this->postJson('/api/bookings/'.$code.'/cancel')->assertOk();

        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'qris'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'payment_not_allowed');
        $this->assertSame(1, Payment::count());
    }

    public function test_cancelled_schedule_rejects_payment_simulation(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer, 'sanctum');
        $code = $this->createBooking('cancelled-schedule');
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'virtual_account'])->assertCreated();

        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $schedule = Schedule::where('trip_code', 'WHOOSH-001-OUT-0600')->firstOrFail();
        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/admin/schedules/'.$schedule->id.'/status', ['status' => 'cancelled'])
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/bookings/'.$code.'/payment/simulate')
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'payment_not_allowed');
    }

    public function test_pending_booking_cannot_retrieve_tickets(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $code = $this->createBooking('pending-tickets');

        $this->getJson('/api/bookings/'.$code.'/tickets')
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'booking_not_paid');
    }

    public function test_fake_ticket_signature_is_rejected(): void
    {
        $code = $this->createPaidBooking('fake-signature');
        $payload = $this->ticketPayload($code);
        $parts = explode('.', $payload);
        $first = substr($parts[1], 0, 1);
        $parts[1] = ($first === 'A' ? 'B' : 'A').substr($parts[1], 1);
        $fakePayload = implode('.', $parts);

        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/tickets/verify', ['payload' => $fakePayload])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'ticket_invalid');
        $this->assertSame(Ticket::STATUS_ISSUED, Ticket::firstOrFail()->status);
    }

    public function test_ticket_cannot_be_used_twice(): void
    {
        $code = $this->createPaidBooking('ticket-double-use');
        $payload = $this->ticketPayload($code);
        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $this->actingAs($admin, 'sanctum');

        $this->postJson('/api/admin/tickets/verify', ['payload' => $payload])
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_USED);
        $this->postJson('/api/admin/tickets/verify', ['payload' => $payload])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'ticket_already_used');
    }

    public function test_ticket_is_expired_after_destination_arrival(): void
    {
        $code = $this->createPaidBooking('ticket-expired');
        $payload = $this->ticketPayload($code);
        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-01-01T06:20:00+07:00'));

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/tickets/verify', ['payload' => $payload])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'ticket_expired');
        $this->assertSame(Ticket::STATUS_ISSUED, Ticket::firstOrFail()->status);
    }

    private function createPaidBooking(string $requestId): string
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $code = $this->createBooking($requestId);
        $this->postJson('/api/bookings/'.$code.'/pay', ['method' => 'virtual_account'])->assertCreated();
        $this->postJson('/api/bookings/'.$code.'/payment/simulate')->assertOk();

        return $code;
    }

    private function ticketPayload(string $code): string
    {
        return $this->getJson('/api/bookings/'.$code.'/tickets')
            ->assertOk()
            ->json('data.0.qr_payload');
    }

    private function createBooking(string $requestId): string
    {
        $schedule = Schedule::where('trip_code', 'WHOOSH-001-OUT-0600')->firstOrFail();
        $seat = Seat::query()
            ->whereHas('coach', fn ($query) => $query
                ->where('class', Coach::CLASS_FIRST)
                ->whereHas('train', fn ($query) => $query->where('code', 'WHOOSH-001')))
            ->firstOrFail();

        return $this->postJson('/api/bookings', [
            'schedule_id' => $schedule->id,
            'origin' => 'HLM',
            'destination' => 'KAW',
            'class' => Coach::CLASS_FIRST,
            'client_request_id' => $requestId,
            'passengers' => [[
                'seat_id' => $seat->id,
                'name' => 'Rina Susanti',
                'identity_type' => 'ktp',
                'identity_number' => '3175010101900001',
            ]],
        ])->assertCreated()->json('data.code');
    }
}
