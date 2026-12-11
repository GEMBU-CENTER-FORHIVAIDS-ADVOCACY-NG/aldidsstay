<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Http\Middleware\EnsureHotelApiKey;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BookingPushTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private Room $room;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Push Hotel',
            'slug' => 'push-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        hotelContext()->set($this->hotel);

        $type = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $this->room = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'number' => '101',
        ]);

        Setting::withoutHotelScope()->updateOrCreate(
            ['team_id' => $this->hotel->id, 'key' => EnsureHotelApiKey::SETTING_KEY],
            ['value' => hash('sha256', 'ask_push_key')],
        );

        $this->url = '/api/v1/admin/hotels/push-hotel/bookings';

        config([
            'services.aldidsstay_sync.base_url' => 'https://online.test/api/v1',
            'services.aldidsstay_sync.api_key' => 'ask_push_key',
        ]);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'reference' => 'HTL-PUSH-1',
            'room_number' => '101',
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'status' => 'confirmed',
            'source' => 'walk_in',
            'subtotal' => 100000,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'total' => 100000,
            'deposit_paid' => 30000,
            'notes' => 'Walk-in at front desk',
            'updated_at' => now()->toIso8601String(),
            'guest' => [
                'name' => 'Walk In Guest',
                'email' => 'walkin@gmail.com',
                'phone' => '08010000000',
                'address' => null,
                'nationality' => null,
            ],
            'payments' => [[
                'reference' => 'PAY-PUSH-1',
                'provider' => 'cash',
                'status' => 'successful',
                'amount' => 30000,
                'fee' => 0,
                'currency' => 'NGN',
                'gateway_reference' => null,
                'paid_at' => now()->toIso8601String(),
            ]],
        ], $overrides);
    }

    public function test_push_endpoint_upserts_booking_guest_and_payment(): void
    {
        $this->postJson($this->url, $this->payload(), ['X-Api-Key' => 'ask_push_key'])
            ->assertCreated()
            ->assertJsonPath('data.reference', 'HTL-PUSH-1')
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.total', 100000);

        $this->assertDatabaseHas('guests', ['email' => 'walkin@gmail.com', 'full_name' => 'Walk In Guest']);
        $this->assertDatabaseHas('payments', [
            'reference' => 'PAY-PUSH-1',
            'amount' => 30000,
            'status' => 'successful',
        ]);

        // Second push with a newer updated_at updates in place.
        $this->postJson($this->url, $this->payload([
            'status' => 'checked_in',
            'updated_at' => now()->addMinute()->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'checked_in');

        $this->assertSame(1, Booking::query()->where('reference', 'HTL-PUSH-1')->count());
        $this->assertSame(1, Guest::query()->where('email', 'walkin@gmail.com')->count());
    }

    public function test_push_endpoint_requires_key_and_ignores_stale_payloads(): void
    {
        $this->postJson($this->url, $this->payload())->assertUnauthorized();

        $this->postJson($this->url, $this->payload(), ['X-Api-Key' => 'ask_push_key'])->assertCreated();

        DB::table('bookings')->where('reference', 'HTL-PUSH-1')
            ->update(['updated_at' => now()->addDay()->toDateTimeString()]);

        $this->postJson($this->url, $this->payload([
            'status' => 'cancelled',
            'updated_at' => now()->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');
    }

    public function test_push_endpoint_rejects_overlapping_room_booking(): void
    {
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $this->room->id,
            'status' => BookingStatus::Confirmed,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
        ]);

        $this->postJson($this->url, $this->payload(), ['X-Api-Key' => 'ask_push_key'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_number']);
    }

    public function test_push_command_sends_local_booking_and_marks_it_pushed(): void
    {
        $guest = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Local Walk In',
            'email' => 'local-walkin@gmail.com',
            'phone' => '08010000001',
        ]);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'reference' => 'HTL-LOCAL-1',
            'room_id' => $this->room->id,
            'guest_id' => $guest->id,
            'status' => BookingStatus::Confirmed,
            'source' => 'walk_in',
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 30000,
        ]);

        Http::fake([
            'online.test/api/v1/admin/hotels/push-hotel/bookings' => Http::response(['data' => ['reference' => 'HTL-LOCAL-1']], 201),
        ]);

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        $this->assertNotNull($booking->fresh()->pushed_online_at);
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/admin/hotels/push-hotel/bookings')
            && $request->header('X-Api-Key')[0] === 'ask_push_key'
            && $request->data()['reference'] === 'HTL-LOCAL-1'
            && $request->data()['room_number'] === '101'
            && $request->data()['guest']['email'] === 'local-walkin@gmail.com');
    }

    public function test_push_command_skips_bookings_pulled_from_online(): void
    {
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $this->room->id,
            'synced_from_online_at' => now(),
        ]);

        // Catalog records from setUp are also marked synced so the push
        // command (which now pushes rooms/types/rates too) sends nothing.
        foreach (['room_types', 'rooms'] as $table) {
            DB::table($table)
                ->where('team_id', $this->hotel->id)
                ->update(['synced_from_online_at' => now(), 'pushed_online_at' => now()]);
        }

        Http::fake();

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        Http::assertNothingSent();
    }
}
