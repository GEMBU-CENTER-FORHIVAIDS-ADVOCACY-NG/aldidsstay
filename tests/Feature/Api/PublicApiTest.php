<?php

namespace Tests\Feature\Api;

use App\Enums\TeamRole;
use App\Http\Middleware\EnsureHotelApiKey;
use App\Models\Booking;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\TableReservation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    private RoomType $roomType;

    private Room $room;

    private MenuItem $item;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'API Hotel',
            'slug' => 'api-hotel',
            'is_public' => true,
            'status' => 'active',
            'tax_percent' => 0,
            'service_charge_percent' => 0,
            'currency' => 'NGN',
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);

        $this->roomType = RoomType::factory()->create([
            'team_id' => $this->hotel->id,
            'base_price' => 50000,
            'capacity' => 2,
        ]);
        $this->room = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $this->roomType->id,
            'number' => '101',
        ]);

        $category = MenuCategory::factory()->create(['team_id' => $this->hotel->id]);
        $this->item = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'name' => 'Api Jollof',
            'price' => 2500,
            'is_available' => true,
            'dietary_tags' => ['vegetarian'],
        ]);
        $this->table = RestaurantTable::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'API T1',
            'capacity' => 4,
            'is_active' => true,
        ]);

        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_api_index_describes_the_api(): void
    {
        $this->getJson('/api/v1')
            ->assertOk()
            ->assertJsonPath('name', 'AldidsStay API')
            ->assertJsonPath('version', 'v1')
            ->assertJsonStructure(['endpoints' => ['hotels', 'rooms', 'bookings', 'menu', 'orders', 'reservations', 'admin_summary']]);
    }

    public function test_hotels_listing_and_suspended_hotel_is_hidden(): void
    {
        Team::factory()->create([
            'name' => 'Closed Hotel',
            'slug' => 'closed-hotel',
            'is_public' => true,
            'status' => 'suspended',
        ]);

        $this->getJson('/api/v1/hotels')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'api-hotel')
            ->assertJsonMissing(['slug' => 'closed-hotel']);

        $this->getJson('/api/v1/hotels/api-hotel')
            ->assertOk()
            ->assertJsonPath('data.name', 'API Hotel')
            ->assertJsonPath('data.currency', 'NGN');

        $this->getJson('/api/v1/hotels/closed-hotel')->assertNotFound();
        $this->getJson('/api/v1/hotels/nope')->assertNotFound();
    }

    public function test_rooms_and_availability_use_server_pricing(): void
    {
        $checkIn = today()->addWeek()->toDateString();
        $checkOut = today()->addWeek()->addDays(2)->toDateString();

        // RoomFactory also creates a bare extra room type, so assert the
        // seeded type is present rather than assuming list position.
        $this->getJson('/api/v1/hotels/api-hotel/rooms?capacity=2&max_price=60000')
            ->assertOk()
            ->assertJsonFragment(['slug' => $this->roomType->slug]);

        $this->getJson("/api/v1/hotels/api-hotel/availability?check_in={$checkIn}&check_out={$checkOut}")
            ->assertOk()
            ->assertJsonPath('data.nights', 2)
            ->assertJsonPath('data.room_types.0.available_rooms.0.number', '101')
            ->assertJsonPath('data.room_types.0.pricing.total', 100000);
    }

    public function test_guest_can_book_via_api_and_overlap_is_rejected(): void
    {
        $payload = [
            'room_type_id' => $this->roomType->id,
            'check_in' => today()->addWeek()->toDateString(),
            'check_out' => today()->addWeek()->addDays(2)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'full_name' => 'Api Guest',
            'email' => 'api-guest@gmail.com',
            'phone' => '08010000000',
            'price' => 1, // tampered price must be ignored
        ];

        $response = $this->postJson('/api/v1/hotels/api-hotel/bookings', $payload)
            ->assertCreated()
            ->assertJsonPath('data.total', 100000)
            ->assertJsonPath('data.status', 'pending');

        $reference = $response->json('data.reference');
        $this->assertNotEmpty($reference);

        // Same room/dates again: no availability left.
        $this->postJson('/api/v1/hotels/api-hotel/bookings', $payload)
            ->assertUnprocessable();

        // Tracking requires the guest email.
        $this->getJson("/api/v1/hotels/api-hotel/bookings/{$reference}")->assertNotFound();
        $this->getJson("/api/v1/hotels/api-hotel/bookings/{$reference}?email=wrong@example.com")->assertNotFound();
        $this->getJson("/api/v1/hotels/api-hotel/bookings/{$reference}?email=api-guest@gmail.com")
            ->assertOk()
            ->assertJsonPath('data.reference', $reference);

        // Cancel with the right email.
        $this->postJson("/api/v1/hotels/api-hotel/bookings/{$reference}/cancel", [
            'email' => 'api-guest@gmail.com',
            'reason' => 'Plans changed',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_guest_can_order_food_via_api_and_track_it(): void
    {
        $response = $this->postJson('/api/v1/hotels/api-hotel/orders', [
            'type' => 'takeaway',
            'contact_name' => 'Api Guest',
            'contact_phone' => '08010000000',
            'contact_email' => 'api-guest@gmail.com',
            'payment_method' => 'pay_at_hotel',
            'items' => [['menu_item_id' => $this->item->id, 'quantity' => 2]],
        ])->assertCreated()
            ->assertJsonPath('data.total', 5000)
            ->assertJsonPath('data.status', 'pending');

        $number = $response->json('data.order_number');

        $this->getJson("/api/v1/hotels/api-hotel/orders/{$number}")->assertNotFound();
        $this->getJson("/api/v1/hotels/api-hotel/orders/{$number}?email=api-guest@gmail.com")
            ->assertOk()
            ->assertJsonPath('data.order_number', $number);
    }

    public function test_menu_and_reservation_endpoints(): void
    {
        $this->getJson('/api/v1/hotels/api-hotel/menu?dietary=vegetarian')
            ->assertOk()
            ->assertJsonPath('data.categories.0.items.0.name', 'Api Jollof');

        $this->getJson('/api/v1/hotels/api-hotel/menu?dietary=vegan')
            ->assertOk()
            ->assertJsonPath('data.categories', []);

        $this->postJson('/api/v1/hotels/api-hotel/reservations', [
            'restaurant_table_id' => $this->table->id,
            'contact_name' => 'Api Guest',
            'contact_phone' => '08010000000',
            'contact_email' => 'api-guest@gmail.com',
            'reservation_date' => today()->addDay()->toDateString(),
            'reservation_time' => '19:00',
            'party_size' => 2,
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $this->assertSame(1, TableReservation::query()->count());

        Setting::put('restaurant.blocked_dates', [today()->addDays(2)->toDateString()]);

        $this->postJson('/api/v1/hotels/api-hotel/reservations', [
            'restaurant_table_id' => $this->table->id,
            'contact_name' => 'Api Guest',
            'contact_phone' => '08010000000',
            'reservation_date' => today()->addDays(2)->toDateString(),
            'reservation_time' => '19:00',
            'party_size' => 2,
        ])->assertUnprocessable();
    }

    public function test_admin_api_requires_the_hotel_key_and_scopes_data(): void
    {
        Booking::factory()->create(['team_id' => $this->hotel->id]);
        Order::factory()->create(['team_id' => $this->hotel->id]);

        $this->getJson('/api/v1/admin/hotels/api-hotel/bookings')->assertUnauthorized();
        $this->getJson('/api/v1/admin/hotels/api-hotel/bookings', ['X-Api-Key' => 'ask_wrong'])->assertUnauthorized();

        Setting::withoutHotelScope()->updateOrCreate(
            ['team_id' => $this->hotel->id, 'key' => EnsureHotelApiKey::SETTING_KEY],
            ['value' => hash('sha256', 'ask_test_key_123')],
        );

        $this->getJson('/api/v1/admin/hotels/api-hotel/bookings', ['X-Api-Key' => 'ask_test_key_123'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/admin/hotels/api-hotel/summary', ['X-Api-Key' => 'ask_test_key_123'])
            ->assertOk()
            ->assertJsonPath('data.hotel.slug', 'api-hotel');

        // The key belongs to this hotel only: another hotel rejects it.
        $other = Team::factory()->create(['slug' => 'other-api-hotel', 'is_public' => true, 'status' => 'active']);
        $this->getJson("/api/v1/admin/hotels/{$other->slug}/bookings", ['X-Api-Key' => 'ask_test_key_123'])
            ->assertUnauthorized();
    }

    public function test_owner_can_generate_and_revoke_the_api_key_from_settings(): void
    {
        $this->actingAs($this->owner)
            ->post(route('settings.api.generate', $this->hotel->slug))
            ->assertRedirect();

        $this->assertNotEmpty(session('generatedApiKey'));
        $stored = Setting::withoutHotelScope()
            ->where('team_id', $this->hotel->id)
            ->where('key', EnsureHotelApiKey::SETTING_KEY)
            ->value('value');
        $this->assertSame(hash('sha256', session('generatedApiKey')), $stored);

        $this->actingAs($this->owner)
            ->post(route('settings.api.revoke', $this->hotel->slug))
            ->assertRedirect();

        $this->assertDatabaseMissing('settings', [
            'team_id' => $this->hotel->id,
            'key' => EnsureHotelApiKey::SETTING_KEY,
        ]);
    }
}
