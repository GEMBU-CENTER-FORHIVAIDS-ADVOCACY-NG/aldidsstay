<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\PaymentGateway;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\HotelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HotelIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    private function hotel(string $name): Team
    {
        return Team::factory()->create([
            'name' => $name,
            'slug' => str($name)->slug()->value(),
            'is_public' => true,
        ]);
    }

    public function test_tenant_rows_are_only_visible_in_the_active_hotel(): void
    {
        $hotelA = $this->hotel('Hotel Alpha');
        $hotelB = $this->hotel('Hotel Beta');

        hotelContext()->set($hotelA);
        $typeA = RoomType::factory()->create(['name' => 'Alpha Deluxe']);
        $roomA = Room::factory()->create(['room_type_id' => $typeA->id]);

        hotelContext()->set($hotelB);
        $typeB = RoomType::factory()->create(['name' => 'Beta Deluxe']);
        $roomB = Room::factory()->create(['room_type_id' => $typeB->id]);

        hotelContext()->set($hotelA);
        $this->assertTrue(RoomType::query()->whereKey($typeA->id)->exists());
        $this->assertFalse(RoomType::query()->whereKey($typeB->id)->exists());
        $this->assertEquals([$roomA->id], Room::query()->pluck('id')->all());

        hotelContext()->set($hotelB);
        $this->assertFalse(RoomType::query()->whereKey($typeA->id)->exists());
        $this->assertTrue(RoomType::query()->whereKey($typeB->id)->exists());
        $this->assertEquals([$roomB->id], Room::query()->pluck('id')->all());
    }

    public function test_creating_a_tenant_record_auto_fills_the_current_hotel(): void
    {
        $hotel = $this->hotel('Auto Hotel');
        hotelContext()->set($hotel);

        $roomType = RoomType::create([
            'name' => 'Standard',
            'slug' => 'standard',
            'base_price' => 25000,
            'capacity' => 2,
        ]);

        $this->assertSame($hotel->id, $roomType->team_id);
        $this->assertTrue($roomType->hotel->is($hotel));
    }

    public function test_tenant_queries_return_nothing_without_a_hotel_context(): void
    {
        $hotel = $this->hotel('Context Hotel');
        hotelContext()->set($hotel);
        RoomType::factory()->create();
        hotelContext()->clear();

        $this->assertSame(0, RoomType::query()->count());
        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(0, Wallet::query()->count());
    }

    public function test_route_binding_cannot_load_another_hotels_record(): void
    {
        Route::get('/_test/bookings/{booking}', fn (Booking $booking) => response()->json([
            'id' => $booking->id,
        ]))->middleware('web');

        $hotelA = $this->hotel('Route Hotel A');
        $hotelB = $this->hotel('Route Hotel B');

        hotelContext()->set($hotelB);
        $bookingB = Booking::factory()->create();

        $user = User::factory()->create();
        $user->teams()->attach($hotelA, ['role' => TeamRole::Receptionist->value]);
        $user->switchTeam($hotelA);

        hotelContext()->clear();

        $this->actingAs($user)
            ->get('/_test/bookings/'.$bookingB->id)
            ->assertNotFound();
    }

    public function test_policy_rejects_a_record_from_another_hotel(): void
    {
        $hotelA = $this->hotel('Policy Hotel A');
        $hotelB = $this->hotel('Policy Hotel B');

        $user = User::factory()->create();
        $user->teams()->attach($hotelA, ['role' => TeamRole::Manager->value]);

        hotelContext()->set($hotelB);
        $bookingB = Booking::factory()->create();

        $this->assertFalse($user->can('view', $bookingB));
        $this->assertFalse($user->can('update', $bookingB));
    }

    public function test_same_user_has_different_roles_in_different_hotels(): void
    {
        $hotelA = $this->hotel('Role Hotel A');
        $hotelB = $this->hotel('Role Hotel B');

        $user = User::factory()->create();
        $user->teams()->attach($hotelA, ['role' => TeamRole::Owner->value]);
        $user->teams()->attach($hotelB, ['role' => TeamRole::Waiter->value]);

        $this->assertTrue($user->hasTeamPermission($hotelA, TeamPermission::ManageSettings));
        $this->assertFalse($user->hasTeamPermission($hotelB, TeamPermission::ManageSettings));
        $this->assertTrue($user->hasTeamPermission($hotelB, TeamPermission::TakeOrders));
        $this->assertFalse($user->hasTeamPermission($hotelB, TeamPermission::ManageBookings));
    }

    public function test_booking_as_a_guest_does_not_grant_staff_access(): void
    {
        $hotel = $this->hotel('Guest Hotel');
        $user = User::factory()->create();

        hotelContext()->set($hotel);
        $guest = Guest::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create(['guest_id' => $guest->id, 'user_id' => $user->id]);

        $this->assertFalse($user->belongsToTeam($hotel));
        $this->assertNull($user->hotelRole($hotel));
        $this->assertFalse($user->hasTeamPermission($hotel, TeamPermission::ManageBookings));
    }

    public function test_platform_wide_and_without_hotel_scope_escape_hatches_work(): void
    {
        $hotelA = $this->hotel('Scope Hotel A');
        $hotelB = $this->hotel('Scope Hotel B');

        hotelContext()->set($hotelA);
        RoomType::factory()->create();
        hotelContext()->set($hotelB);
        RoomType::factory()->create();

        hotelContext()->set($hotelA);
        $this->assertSame(1, RoomType::query()->count());
        $this->assertSame(2, RoomType::withoutHotelScope()->count());
        $this->assertSame(2, hotelScope(fn () => RoomType::query()->count()));
        $this->assertSame(1, RoomType::query()->count());
    }

    public function test_gateway_secrets_are_never_serialized(): void
    {
        $hotel = $this->hotel('Secret Hotel');
        hotelContext()->set($hotel);

        $gateway = PaymentGateway::factory()->create();
        $array = $gateway->toArray();

        $this->assertArrayNotHasKey('secret_key', $array);
        $this->assertArrayNotHasKey('webhook_secret', $array);
        $this->assertArrayNotHasKey('encryption_key', $array);
        $this->assertArrayHasKey('public_key', $array);
    }

    public function test_seeder_creates_two_independent_hotels(): void
    {
        $this->seed(HotelSeeder::class);

        $this->assertSame(2, Team::query()->where('is_personal', false)->count());

        $hotelA = Team::query()->where('slug', 'lagos-grand')->firstOrFail();
        $hotelB = Team::query()->where('slug', 'abuja-serenity')->firstOrFail();

        hotelContext()->set($hotelA);
        $roomsA = Room::query()->pluck('id');
        $bookingsA = Booking::query()->pluck('id');
        $this->assertGreaterThan(0, $roomsA->count());
        $this->assertGreaterThan(0, $bookingsA->count());

        hotelContext()->set($hotelB);
        $roomsB = Room::query()->pluck('id');
        $bookingsB = Booking::query()->pluck('id');
        $this->assertGreaterThan(0, $roomsB->count());
        $this->assertGreaterThan(0, $bookingsB->count());

        $this->assertCount(0, $roomsA->intersect($roomsB));
        $this->assertCount(0, $bookingsA->intersect($bookingsB));
    }
}
