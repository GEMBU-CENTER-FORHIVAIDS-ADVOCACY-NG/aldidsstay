<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncFromOnlineTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Sync Hotel',
            'slug' => 'api-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        hotelContext()->set($this->hotel);

        $type = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'number' => '101',
        ]);

        $category = MenuCategory::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Breakfast',
        ]);
        // Simulate seeded data whose slugs carry random suffixes that do
        // not match the online slugs (the duplicate-category bug).
        DB::table('menu_categories')
            ->where('id', $category->id)
            ->update(['slug' => 'breakfast-977922']);

        $item = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'name' => 'Api Jollof',
            'price' => 2500,
        ]);
        DB::table('menu_items')
            ->where('id', $item->id)
            ->update(['slug' => 'api-jollof-555555']);

        config([
            'services.aldidsstay_sync.base_url' => 'https://online.test/api/v1',
            'services.aldidsstay_sync.api_key' => 'ask_test_key',
        ]);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function bookingPayload(string $status = 'confirmed', string $updatedAt = '2026-12-11T10:00:00+00:00'): array
    {
        return [
            'reference' => 'HTL-SYNC-1',
            'status' => $status,
            'status_label' => ucfirst($status),
            'check_in' => '2026-12-24',
            'check_out' => '2026-12-26',
            'nights' => 2,
            'adults' => 2,
            'children' => 0,
            'room' => ['id' => 999, 'number' => '101', 'floor' => '1'],
            'room_type' => 'Standard',
            'guest' => ['name' => 'Sync Guest', 'email' => 'sync-guest@example.com', 'phone' => '08010000000'],
            'subtotal' => 100000,
            'discount' => 0,
            'promo_code' => null,
            'tax' => 0,
            'service_charge' => 0,
            'total' => 100000,
            'deposit_paid' => 30000,
            'outstanding' => 70000,
            'notes' => null,
            'source' => 'online',
            'created_at' => '2026-12-11T09:00:00+00:00',
            'updated_at' => $updatedAt,
            'payments' => [[
                'reference' => 'PAY-SYNC-1',
                'gateway_reference' => 'PSK-••••1234',
                'provider' => 'paystack',
                'status' => 'successful',
                'amount' => 30000,
                'fee' => 0,
                'currency' => 'NGN',
                'paid_at' => '2026-12-11T09:30:00+00:00',
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function orderPayload(string $status = 'preparing', string $updatedAt = '2026-12-11T10:05:00+00:00'): array
    {
        return [
            'order_number' => 'ORD-SYNC-1',
            'status' => $status,
            'status_label' => ucfirst($status),
            'type' => 'takeaway',
            'type_label' => 'Takeaway',
            'channel' => 'online',
            'table' => null,
            'guest' => ['name' => 'Sync Guest', 'email' => 'sync-guest@example.com', 'phone' => '08010000000'],
            'booking_reference' => null,
            'items' => [[
                'menu_item_id' => 999,
                'name' => 'Api Jollof',
                'quantity' => 2,
                'unit_price' => 2500,
                'notes' => null,
                'total' => 5000,
            ]],
            'subtotal' => 5000,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'tip' => 0,
            'total' => 5000,
            'paid' => 0,
            'outstanding' => 5000,
            'notes' => null,
            'created_at' => '2026-12-11T09:15:00+00:00',
            'updated_at' => $updatedAt,
            'payments' => [],
        ];
    }

    private function fakeOnlineApi(): void
    {
        // First sync (no watermark yet) returns the original states; later
        // syncs (updated_since present) return advanced statuses with
        // newer updated_at values, like the real API would after changes.
        Http::fake(function (HttpRequest $request) {
            $isIncremental = str_contains($request->url(), 'updated_since=');
            $meta = ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1];

            if (str_contains($request->url(), '/admin/hotels/api-hotel/rooms')) {
                return Http::response([
                    'data' => [[
                        'id' => 47,
                        'name' => 'Deluxe King',
                        'slug' => 'deluxe-king',
                        'description' => null,
                        'base_price' => 95000,
                        'capacity' => 2,
                        'bed_type' => 'King',
                        'size' => 12,
                        'amenities' => ['wifi'],
                        'images' => [],
                        'is_active' => true,
                        'rooms' => [
                            ['id' => 41, 'number' => '101', 'floor' => '1', 'status' => 'available'],
                            ['id' => 44, 'number' => '200', 'floor' => 'First', 'status' => 'available'],
                        ],
                    ]],
                ]);
            }

            if (str_contains($request->url(), '/admin/hotels/api-hotel/menu')) {
                return Http::response([
                    'data' => [
                        [
                            'id' => 51,
                            'category_id' => 9,
                            'category' => 'Mains',
                            'name' => 'Api Jollof',
                            'slug' => 'api-jollof',
                            'description' => null,
                            'price' => 2500,
                            'image_url' => null,
                            'is_available' => true,
                            'is_featured' => false,
                            'dietary_tags' => [],
                            'preparation_time' => 15,
                            'station' => 'kitchen',
                            'barcode' => null,
                        ],
                        [
                            'id' => 52,
                            'category_id' => 9,
                            'category' => 'Mains',
                            'name' => 'Online Suya',
                            'slug' => 'online-suya',
                            'description' => 'Spicy skewers',
                            'price' => 4000,
                            'image_url' => null,
                            'is_available' => true,
                            'is_featured' => true,
                            'dietary_tags' => ['spicy'],
                            'preparation_time' => 10,
                            'station' => 'kitchen',
                            'barcode' => '1234567890123',
                        ],
                        [
                            'id' => 53,
                            'category_id' => 10,
                            'category' => 'Breakfast',
                            'name' => 'Early Eggs',
                            'slug' => 'early-eggs',
                            'description' => null,
                            'price' => 1800,
                            'image_url' => null,
                            'is_available' => true,
                            'is_featured' => false,
                            'dietary_tags' => [],
                            'preparation_time' => 8,
                            'station' => 'kitchen',
                            'barcode' => null,
                        ],
                    ],
                ]);
            }

            if (str_contains($request->url(), '/admin/hotels/api-hotel/rates')) {
                return Http::response([
                    'data' => [[
                        'id' => 77,
                        'room_type_slug' => 'deluxe-king',
                        'starts_on' => '2026-12-24',
                        'ends_on' => '2026-12-31',
                        'nightly_rate' => 120000,
                        'label' => 'Festive',
                        'updated_at' => '2026-12-11T10:00:00+00:00',
                    ]],
                ]);
            }

            if (str_contains($request->url(), '/admin/hotels/api-hotel/bookings')) {
                return Http::response([
                    'data' => [$this->bookingPayload(
                        $isIncremental ? 'checked_in' : 'confirmed',
                        $isIncremental ? '2026-12-11T10:10:00+00:00' : '2026-12-11T10:00:00+00:00',
                    )],
                    'meta' => $meta,
                ]);
            }

            if (str_contains($request->url(), '/admin/hotels/api-hotel/orders')) {
                return Http::response([
                    'data' => [$this->orderPayload(
                        $isIncremental ? 'ready' : 'preparing',
                        $isIncremental ? '2026-12-11T10:15:00+00:00' : '2026-12-11T10:05:00+00:00',
                    )],
                    'meta' => $meta,
                ]);
            }

            return Http::response([], 404);
        });
    }

    public function test_sync_pulls_bookings_orders_and_payments_and_sets_watermark(): void
    {
        $this->fakeOnlineApi();

        $this->artisan('sync:online', ['--hotel' => 'api-hotel'])->assertExitCode(0);
        hotelContext()->set($this->hotel);

        $this->assertDatabaseHas('guests', ['email' => 'sync-guest@example.com', 'full_name' => 'Sync Guest']);
        $this->assertDatabaseHas('bookings', [
            'team_id' => $this->hotel->id,
            'reference' => 'HTL-SYNC-1',
            'status' => 'confirmed',
            'total' => 100000,
            'deposit_paid' => 30000,
        ]);
        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'reference' => 'PAY-SYNC-1',
            'amount' => 30000,
            'status' => 'successful',
        ]);

        $order = Order::query()->where('order_number', 'ORD-SYNC-1')->firstOrFail();
        $this->assertSame('preparing', $order->status->value);
        $this->assertCount(1, $order->items);
        $this->assertSame('Api Jollof', $order->items->first()->menuItem->name);

        $this->assertSame(
            '2026-12-11T10:05:00+00:00',
            Setting::get('api_sync.api-hotel.last_synced_at'),
        );

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/admin/hotels/api-hotel/bookings')
            && $request->header('X-Api-Key')[0] === 'ask_test_key');

        // Catalog sync: room added online exists locally, as does the
        // menu-only item (categories created on demand).
        $this->assertDatabaseHas('rooms', ['team_id' => $this->hotel->id, 'number' => '200', 'status' => 'available']);
        $rate = DB::table('room_rate_overrides')
            ->where('team_id', $this->hotel->id)
            ->whereDate('starts_on', '2026-12-24')
            ->first();
        $this->assertNotNull($rate);
        $this->assertEquals(120000, (float) $rate->nightly_rate);
        $this->assertSame('Festive', $rate->label);
        $this->assertDatabaseHas('menu_items', ['team_id' => $this->hotel->id, 'name' => 'Online Suya', 'price' => 4000]);
    }

    public function test_second_sync_updates_status_instead_of_duplicating(): void
    {
        $this->fakeOnlineApi();
        $this->artisan('sync:online', ['--hotel' => 'api-hotel'])->assertExitCode(0);

        $this->artisan('sync:online', ['--hotel' => 'api-hotel'])->assertExitCode(0);
        hotelContext()->set($this->hotel);

        $this->assertSame(1, Booking::query()->where('reference', 'HTL-SYNC-1')->count());
        $this->assertDatabaseHas('bookings', ['reference' => 'HTL-SYNC-1', 'status' => 'checked_in']);
        $this->assertSame(1, Order::query()->where('order_number', 'ORD-SYNC-1')->count());
        $this->assertDatabaseHas('orders', ['order_number' => 'ORD-SYNC-1', 'status' => 'ready']);
        $this->assertSame(1, Payment::query()->where('reference', 'PAY-SYNC-1')->count());

        // Repeated syncs must not re-insert categories/items whose seeded
        // slugs carry suffixes (matched by name now, not slug only).
        $this->assertSame(1, MenuCategory::query()->whereRaw('LOWER(TRIM(name)) = ?', ['breakfast'])->count());
        $this->assertSame(1, MenuItem::query()->where('name', 'Api Jollof')->count());
        $this->assertSame(1, MenuItem::query()->where('name', 'Early Eggs')->count());
        $this->assertSame(1, DB::table('room_rate_overrides')->where('team_id', $this->hotel->id)->whereDate('starts_on', '2026-12-24')->count());

        // Second run sends the watermark back as updated_since.
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'updated_since=2026-12-11T10%3A05%3A00%2B00%3A00')
            || str_contains($request->url(), 'updated_since=2026-12-11T10:05:00'));
    }

    public function test_sync_is_a_noop_without_online_config(): void
    {
        config([
            'services.aldidsstay_sync.base_url' => '',
            'services.aldidsstay_sync.api_key' => '',
        ]);

        Http::fake();

        $this->artisan('sync:online', ['--hotel' => 'api-hotel'])->assertExitCode(0);

        $this->assertSame(0, Booking::count());
        Http::assertNothingSent();
    }
}
