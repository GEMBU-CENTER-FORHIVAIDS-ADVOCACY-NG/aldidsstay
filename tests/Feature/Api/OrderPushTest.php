<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Http\Middleware\EnsureHotelApiKey;
use App\Models\Guest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderPushTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private MenuItem $item;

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

        $category = MenuCategory::factory()->create(['team_id' => $this->hotel->id]);
        $this->item = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'name' => 'Push Burger',
            'price' => 2500,
        ]);

        Setting::withoutHotelScope()->updateOrCreate(
            ['team_id' => $this->hotel->id, 'key' => EnsureHotelApiKey::SETTING_KEY],
            ['value' => hash('sha256', 'ask_push_key')],
        );

        $this->url = '/api/v1/admin/hotels/push-hotel/orders';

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
            'order_number' => 'ORD-PUSH-1',
            'status' => 'preparing',
            'type' => 'dine_in',
            'channel' => 'pos',
            'table' => null,
            'booking_reference' => null,
            'subtotal' => 5000,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'tip' => 0,
            'total' => 5000,
            'notes' => null,
            'updated_at' => now()->toIso8601String(),
            'guest' => [
                'name' => 'Push Guest',
                'email' => 'push-guest@gmail.com',
                'phone' => '08010000000',
                'address' => null,
                'nationality' => null,
            ],
            'items' => [[
                'name' => 'Push Burger',
                'quantity' => 2,
                'unit_price' => 2500,
                'notes' => null,
            ]],
            'payments' => [],
            'offline_payments' => [[
                'reference' => 'OFF-PUSH-1',
                'method' => 'cash',
                'amount' => 2500,
                'paid_at' => now()->toIso8601String(),
            ]],
        ], $overrides);
    }

    public function test_push_endpoint_upserts_order_guest_items_and_offline_payment(): void
    {
        $this->postJson($this->url, $this->payload())->assertUnauthorized();

        $this->postJson($this->url, $this->payload(), ['X-Api-Key' => 'ask_push_key'])
            ->assertCreated()
            ->assertJsonPath('data.order_number', 'ORD-PUSH-1')
            ->assertJsonPath('data.status', 'preparing')
            ->assertJsonPath('data.total', 5000);

        $this->assertDatabaseHas('guests', ['email' => 'push-guest@gmail.com']);
        $this->assertDatabaseHas('order_payments', ['reference' => 'OFF-PUSH-1', 'amount' => 2500]);

        $order = Order::query()->where('order_number', 'ORD-PUSH-1')->firstOrFail();
        $this->assertCount(1, $order->items);
        $this->assertSame('Push Burger', $order->items->first()->menuItem->name);
        $this->assertEquals(2500, (float) $order->paidAmount());

        $this->postJson($this->url, $this->payload([
            'status' => 'ready',
            'updated_at' => now()->addMinute()->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ready');

        $this->assertSame(1, Order::query()->where('order_number', 'ORD-PUSH-1')->count());
        $this->assertSame(1, Guest::query()->where('email', 'push-guest@gmail.com')->count());
        $this->assertCount(1, $order->fresh()->items);
    }

    public function test_push_endpoint_ignores_stale_order_payloads(): void
    {
        $this->postJson($this->url, $this->payload(), ['X-Api-Key' => 'ask_push_key'])->assertCreated();

        DB::table('orders')->where('order_number', 'ORD-PUSH-1')
            ->update(['updated_at' => now()->addDay()->toDateTimeString()]);

        $this->postJson($this->url, $this->payload([
            'status' => 'served',
            'updated_at' => now()->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'preparing');
    }

    private function localOrder(array $attributes = []): Order
    {
        $guest = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Local Diner',
            'email' => 'local-diner@gmail.com',
            'phone' => '08010000001',
        ]);

        $order = Order::factory()->create(array_merge([
            'team_id' => $this->hotel->id,
            'order_number' => 'ORD-LOCAL-1',
            'guest_id' => $guest->id,
            'status' => OrderStatus::Preparing,
            'total' => 5000,
            'subtotal' => 5000,
        ], $attributes));

        $order->items()->create([
            'team_id' => $this->hotel->id,
            'menu_item_id' => $this->item->id,
            'quantity' => 2,
            'unit_price' => 2500,
        ]);

        return $order;
    }

    public function test_push_command_sends_local_order_and_marks_it_pushed(): void
    {
        $order = $this->localOrder();

        Http::fake([
            'online.test/api/v1/admin/hotels/push-hotel/orders' => Http::response(['data' => ['order_number' => 'ORD-LOCAL-1']], 201),
        ]);

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        $this->assertNotNull($order->fresh()->pushed_online_at);
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/admin/hotels/push-hotel/orders')
            && $request->data()['order_number'] === 'ORD-LOCAL-1'
            && $request->data()['status'] === 'preparing'
            && $request->data()['items'][0]['name'] === 'Push Burger');
    }

    public function test_push_command_repushes_pulled_order_after_local_status_change(): void
    {
        $order = $this->localOrder([
            'synced_from_online_at' => now()->subHour(),
            'pushed_online_at' => now()->subHour(),
        ]);

        // Local POS edit after the pull (the kitchen-board regression):
        // updated_at now exceeds both markers, so it must push again
        // instead of being overwritten by the next pull.
        $order->forceFill(['status' => OrderStatus::Ready])->save();

        Http::fake([
            'online.test/api/v1/admin/hotels/push-hotel/orders' => Http::response(['data' => ['order_number' => 'ORD-LOCAL-1']], 200),
        ]);

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'POST'
            && ($request->data()['status'] ?? null) === 'ready');
        $this->assertTrue($order->fresh()->pushed_online_at->gt(now()->subHour()));
    }

    public function test_push_command_skips_orders_pulled_from_online_without_local_changes(): void
    {
        $this->localOrder([
            'synced_from_online_at' => now(),
            'pushed_online_at' => now(),
        ]);

        Http::fake();

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        Http::assertNothingSent();
    }
}
