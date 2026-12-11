<?php

namespace Tests\Feature\Site;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Enums\WalletTransactionCategory;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\TableReservation;
use App\Models\Team;
use App\Models\User;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OrderConfirmed;
use App\Services\Payments\PaymentSettings;
use App\Services\Wallets\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\ResponseFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GuestRestaurantTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    private MenuCategory $category;

    private MenuItem $item;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Restaurant Hotel',
            'slug' => 'restaurant-hotel',
            'is_public' => true,
            'status' => 'active',
            'tax_percent' => 0,
            'service_charge_percent' => 0,
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);

        $this->category = MenuCategory::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Mains',
            'slug' => 'mains',
        ]);
        $this->item = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $this->category->id,
            'name' => 'Jollof Rice',
            'price' => 2500,
            'is_available' => true,
            'dietary_tags' => ['vegetarian', 'spicy'],
        ]);
        $this->table = RestaurantTable::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'T1',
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

    public function test_guest_can_place_a_takeaway_order_and_pay_at_the_hotel(): void
    {
        $response = $this->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload());

        // The guest gets one confirmation; staff get the separate staff
        // notification — never a second copy of the guest email.
        Notification::assertSentOnDemand(OrderConfirmed::class);
        Notification::assertSentTo($this->owner, NewOrderForStaff::class);
        Notification::assertNotSentTo($this->owner, OrderConfirmed::class);

        $order = Order::firstOrFail();
        $response->assertRedirect();
        $this->assertStringContainsString('/my-orders/'.$order->order_number, (string) $response->headers->get('Location'));
        $this->assertSame(OrderChannel::Online, $order->channel);
        $this->assertSame(OrderType::Takeaway, $order->type);
        $this->assertEquals(5000, (float) $order->total);
        $this->assertNotNull($order->guest_id);
        $this->assertDatabaseHas('guests', ['email' => 'dinah@example.com', 'team_id' => $this->hotel->id]);
    }

    public function test_server_rejects_unavailable_items_and_occupied_tables(): void
    {
        $soldOut = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $this->category->id,
            'is_available' => false,
        ]);

        $this->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
            'items' => [['menu_item_id' => $soldOut->id, 'quantity' => 1]],
        ]))->assertSessionHasErrors('items.0.menu_item_id');

        Order::create([
            'team_id' => $this->hotel->id,
            'order_number' => 'ORD-EXISTING-1',
            'restaurant_table_id' => $this->table->id,
            'type' => OrderType::DineIn,
            'channel' => OrderChannel::Online,
            'status' => OrderStatus::Pending,
            'subtotal' => 1000,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'total' => 1000,
        ]);

        $this->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
            'type' => 'dine_in',
            'restaurant_table_id' => $this->table->id,
        ]))->assertSessionHasErrors('restaurant_table_id');
    }

    public function test_room_service_order_is_charged_to_the_checked_in_booking_folio(): void
    {
        $booking = $this->checkedInBooking();

        $this->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
            'type' => 'room_service',
            'booking_reference' => $booking->reference,
        ]))->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame($booking->id, $order->booking_id);
        $this->assertDatabaseHas('booking_charges', [
            'booking_id' => $booking->id,
            'source' => 'restaurant',
            'amount' => 5000,
        ]);
        $this->assertTrue($order->fresh()->isFullyPaid());
    }

    public function test_guest_can_part_pay_an_order_from_their_hotel_wallet(): void
    {
        $guestUser = User::factory()->create(['email' => 'wallet-guest@example.com']);
        $wallet = app(WalletService::class)->walletForUser($this->hotel, $guestUser);
        app(WalletService::class)->credit($wallet, '4000.00', WalletTransactionCategory::Topup, 'WTX-ORDER-TEST');

        $this->actingAs($guestUser)
            ->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
                'payment_method' => 'wallet',
                'wallet_amount' => 3000,
                'contact_name' => $guestUser->name,
                'contact_email' => $guestUser->email,
            ]))
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertEquals(1000, (float) $wallet->fresh()->balance);
        $this->assertEquals(3000, (float) $order->onlinePayments()->where('provider', PaymentProvider::Wallet->value)->sum('amount'));
        $this->assertEquals(2000, $order->fresh()->outstandingAmount());
    }

    public function test_online_order_payment_initializes_and_settles_by_webhook(): void
    {
        PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_public1234',
            'secret_key' => 'sk_test_secret123456',
            'webhook_secret' => 'whsec_order_secret1234',
        ]);
        app(PaymentSettings::class)->clearCache($this->hotel);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.example/order',
                    'reference' => 'PSK-ORDER-1',
                ],
            ]),
        ]);

        $this->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
            'payment_method' => 'paystack',
            'contact_email' => 'payer@example.com',
        ]))->assertRedirect('https://checkout.example/order');

        $order = Order::firstOrFail();
        $payment = $order->onlinePayments()->firstOrFail();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertEquals(5000, (float) $payment->amount);

        $content = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => 500000,
                'currency' => 'NGN',
            ],
        ]);

        $this->call(
            'POST',
            route('webhooks.paystack', $this->hotel->slug),
            [],
            [],
            [],
            [
                'HTTP_X-PAYSTACK-SIGNATURE' => hash_hmac('sha512', $content, 'whsec_order_secret1234'),
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $content,
        )->assertOk();

        $this->assertSame(PaymentStatus::Successful, $payment->fresh()->status);
        $this->assertTrue($order->fresh()->isFullyPaid());
    }

    public function test_inertia_checkout_redirects_to_gateway_via_location_response(): void
    {
        PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_public1234',
            'secret_key' => 'sk_test_secret123456',
            'webhook_secret' => 'whsec_order_secret1234',
        ]);
        app(PaymentSettings::class)->clearCache($this->hotel);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.example/order',
                    'reference' => 'PSK-ORDER-2',
                ],
            ]),
        ]);

        // The checkout form submits via Inertia XHR; a plain redirect away
        // gets swallowed by the XHR. Inertia::location answers 409 +
        // X-Inertia-Location so the browser hard-navigates to Paystack.
        $version = app(ResponseFactory::class)->getVersion();

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
        ])->post(route('public.orders.store', $this->hotel->slug), $this->orderPayload([
            'payment_method' => 'paystack',
            'contact_email' => 'payer@example.com',
        ]))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.example/order');
    }

    public function test_guests_can_track_their_order_and_list_their_orders(): void
    {
        $guestUser = User::factory()->create();
        $order = Order::create([
            'team_id' => $this->hotel->id,
            'order_number' => 'ORD-TRACK-1',
            'user_id' => $guestUser->id,
            'type' => OrderType::Takeaway,
            'channel' => OrderChannel::Online,
            'status' => OrderStatus::Preparing,
            'subtotal' => 2500,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'total' => 2500,
        ]);

        $this->get(route('public.orders.show', [$this->hotel->slug, $order->order_number]))
            ->assertForbidden();

        $this->actingAs($guestUser)
            ->get(route('public.orders.show', [$this->hotel->slug, $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/order/show')
                ->where('order.number', $order->order_number)
                ->where('order.statusLabel', 'Preparing'));

        $this->actingAs($guestUser)
            ->get(route('public.orders.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/order/my-orders')
                ->has('orders.data', 1));
    }

    public function test_public_menu_filters_by_category_dietary_and_price_and_shows_sold_out(): void
    {
        MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $this->category->id,
            'name' => 'Expensive Steak',
            'price' => 9000,
            'is_available' => true,
            'dietary_tags' => ['gluten-free'],
        ]);
        $soldOut = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $this->category->id,
            'name' => 'Sold Out Soup',
            'price' => 1200,
            'is_available' => false,
            'dietary_tags' => ['vegetarian'],
        ]);

        $this->get(route('public.menu', $this->hotel->slug).'?dietary=vegetarian&max_price=3000')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/menu')
                ->where('filters.dietary', 'vegetarian')
                ->where('filters.max_price', 3000)
                ->has('categories.0.items', 2)
                ->where('categories.0.items.1.name', 'Sold Out Soup'));

        $this->assertFalse($soldOut->fresh()->is_available);
    }

    public function test_guest_can_reserve_a_table_cancel_it_and_blocked_dates_are_enforced(): void
    {
        $payload = [
            'restaurant_table_id' => $this->table->id,
            'contact_name' => 'Ada Lovelace',
            'contact_phone' => '08010000000',
            'contact_email' => 'ada@example.com',
            'reservation_date' => now()->addDay()->toDateString(),
            'reservation_time' => '19:00',
            'party_size' => 2,
        ];

        $this->post(route('public.reservations.store', $this->hotel->slug), $payload)
            ->assertRedirect();

        $reservation = TableReservation::firstOrFail();
        $this->assertSame(ReservationStatus::Pending, $reservation->status);

        // Same table within the turnover window is rejected.
        $this->post(route('public.reservations.store', $this->hotel->slug), $payload)
            ->assertSessionHasErrors('reservation_time');

        $signedCancel = URL::temporarySignedRoute(
            'public.reservations.cancel',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'reservation' => $reservation->id],
        );
        $this->post($signedCancel, [])
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);

        Setting::put('restaurant.blocked_dates', [now()->addDays(3)->toDateString()]);
        $this->post(route('public.reservations.store', $this->hotel->slug), [
            ...$payload,
            'reservation_date' => now()->addDays(3)->toDateString(),
        ])->assertSessionHasErrors('reservation_date');
    }

    /** @return array<string, mixed> */
    private function orderPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'takeaway',
            'contact_name' => 'Dinah Guest',
            'contact_phone' => '08020000000',
            'contact_email' => 'dinah@example.com',
            'payment_method' => 'pay_at_hotel',
            'items' => [['menu_item_id' => $this->item->id, 'quantity' => 2]],
        ], $overrides);
    }

    private function checkedInBooking(): Booking
    {
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $room = Room::create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
            'number' => '101',
            'floor' => '1',
            'status' => RoomStatus::Occupied,
        ]);
        $guest = Guest::factory()->create(['team_id' => $this->hotel->id]);

        return Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'guest_id' => $guest->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDay(),
            'check_out' => today()->addDay(),
            'total' => 50000,
            'subtotal' => 50000,
        ]);
    }
}
