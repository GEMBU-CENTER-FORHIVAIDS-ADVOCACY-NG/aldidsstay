<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\TeamRole;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\InventoryItem;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\StockMovement;
use App\Models\Team;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['slug' => 'report-hotel']);
        $this->manager = User::factory()->create();
        $this->manager->teams()->attach($this->hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($this->hotel);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();
        parent::tearDown();
    }

    public function test_inventory_stock_report_shows_stock_levels_and_period_movements(): void
    {
        $coffee = InventoryItem::create([
            'team_id' => $this->hotel->id,
            'name' => 'Coffee beans',
            'sku' => 'COF-001',
            'unit' => 'kg',
            'current_stock' => 3,
            'reorder_level' => 5,
            'unit_cost' => 12.50,
            'is_active' => true,
        ]);
        InventoryItem::create([
            'team_id' => $this->hotel->id,
            'name' => 'Empty bottle',
            'unit' => 'pcs',
            'current_stock' => 0,
            'reorder_level' => 0,
            'is_active' => true,
        ]);
        InventoryItem::create([
            'team_id' => $this->hotel->id,
            'name' => 'Inactive towel',
            'unit' => 'pcs',
            'current_stock' => 5,
            'reorder_level' => 2,
            'unit_cost' => 2,
            'is_active' => false,
        ]);

        $movementTime = now()->startOfDay()->addHours(8);
        StockMovement::create([
            'team_id' => $this->hotel->id,
            'inventory_item_id' => $coffee->id,
            'type' => 'in',
            'quantity' => 5,
            'balance_after' => 5,
            'reason' => 'Delivery',
            'created_by' => $this->manager->id,
            'created_at' => $movementTime,
        ]);
        StockMovement::create([
            'team_id' => $this->hotel->id,
            'inventory_item_id' => $coffee->id,
            'type' => 'sale',
            'quantity' => -2,
            'balance_after' => 3,
            'reason' => 'Order sale',
            'created_by' => $this->manager->id,
            'created_at' => $movementTime->copy()->addHour(),
        ]);

        $date = now()->toDateString();
        $this->actingAs($this->manager)
            ->get(route('admin.reports.inventory', [$this->hotel->slug, 'from' => $date, 'to' => $date]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/inventory')
                ->where('report.summary.items', 3)
                ->where('report.summary.active', 2)
                ->where('report.summary.lowStock', 2)
                ->where('report.summary.outOfStock', 1)
                ->where('report.summary.stockValue', 47.5)
                ->where('report.summary.movements', 2)
                ->where('report.items', fn ($items) => collect($items)->contains(fn ($item) => $item['name'] === 'Coffee beans'
                    && $item['isLowStock']
                    && $item['movementsCount'] === 2))
                ->where('report.movementTypes', fn ($types) => collect($types)->contains(fn ($type) => $type['type'] === 'sale'
                    && (float) $type['qtyOut'] === 2.0))
                ->where('report.consumption', fn ($items) => collect($items)->contains(fn ($item) => $item['name'] === 'Coffee beans'
                    && (float) $item['quantity'] === 2.0)));

        $response = $this->actingAs($this->manager)
            ->get(route('admin.reports.inventory', [$this->hotel->slug, 'from' => $date, 'to' => $date, 'export' => 'csv']));

        $response->assertOk()->assertDownload(sprintf('inventory-report-%s-to-%s.csv', $date, $date));
        $this->assertStringContainsString('Inventory items', $response->streamedContent());
        $this->assertStringContainsString('Coffee beans', $response->streamedContent());
        $this->assertStringContainsString('37.5', $response->streamedContent());
    }

    public function test_hotel_report_includes_occupancy_and_booking_breakdowns(): void
    {
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $room = Room::factory()->create(['team_id' => $this->hotel->id, 'room_type_id' => $roomType->id]);

        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'source' => BookingSource::Online,
            'status' => BookingStatus::Confirmed,
            'total' => 500,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'source' => BookingSource::WalkIn,
            'status' => BookingStatus::Confirmed,
            'total' => 300,
            'check_in' => now()->addDays(2)->toDateString(),
            'check_out' => now()->addDays(3)->toDateString(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/index')
                ->where('scope', 'hotel')
                ->has('report.bookingsBySource')
                ->has('report.occupancySeries', 7)
                ->has('report.bookingsByStatus')
                ->has('report.salesByGuest', 0)
                ->has('report.salesByRoom', 0)
                ->has('report.salesByRoomCategory')
                ->where('report.bookingsBySource', fn ($rows) => collect($rows)->contains(fn ($r) => $r['source'] === 'Online' && $r['count'] === 1))
                ->where('report.salesByRoomCategory', fn ($rows) => collect($rows)->contains(fn ($r) => $r['category'] === $roomType->name && $r['bookings'] === 2)));
    }

    public function test_wallet_funding_is_reported_for_hotel_and_restaurant_scopes(): void
    {
        $date = now()->toDateString();

        WalletTransaction::factory()->create([
            'team_id' => $this->hotel->id,
            'category' => WalletTransactionCategory::Topup,
            'type' => WalletTransactionType::Credit,
            'amount' => 125.40,
            'created_at' => now(),
        ]);
        WalletTransaction::factory()->create([
            'team_id' => $this->hotel->id,
            'category' => WalletTransactionCategory::Bonus,
            'type' => WalletTransactionType::Credit,
            'amount' => 25,
            'created_at' => now(),
        ]);
        WalletTransaction::factory()->create([
            'team_id' => $this->hotel->id,
            'category' => WalletTransactionCategory::Topup,
            'type' => WalletTransactionType::Debit,
            'amount' => 50,
            'created_at' => now(),
        ]);
        WalletTransaction::factory()->create([
            'team_id' => $this->hotel->id,
            'category' => WalletTransactionCategory::Topup,
            'type' => WalletTransactionType::Credit,
            'amount' => 999,
            'created_at' => now()->subDays(8),
        ]);

        foreach (['hotel', 'restaurant'] as $scope) {
            $this->actingAs($this->manager)
                ->get(route('admin.reports.index', [
                    $this->hotel->slug,
                    'scope' => $scope,
                    'from' => $date,
                    'to' => $date,
                ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('report.metrics.walletFunding', 125.4)
                    ->where('report.salesByMethod', fn ($rows) => collect($rows)->contains(
                        fn ($row) => $row['method'] === 'Wallet funding' && (float) $row['total'] === 125.4,
                    )));

            $csv = $this->actingAs($this->manager)
                ->get(route('admin.reports.index', [
                    $this->hotel->slug,
                    'scope' => $scope,
                    'from' => $date,
                    'to' => $date,
                    'export' => 'csv',
                ]));

            $csv->assertOk()->assertDownload();
            $this->assertStringContainsString('Wallet funding', $csv->streamedContent());
            $this->assertStringContainsString('125.4', $csv->streamedContent());
        }
    }

    public function test_hotel_guest_and_room_sales_page_filters_and_paginates_both_breakdowns(): void
    {
        $date = now()->toDateString();
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);

        foreach (range(1, 26) as $number) {
            $guest = Guest::factory()->create([
                'team_id' => $this->hotel->id,
                'full_name' => "Hotel Guest {$number}",
                'email' => "hotel-guest{$number}@example.test",
            ]);
            $room = Room::factory()->create([
                'team_id' => $this->hotel->id,
                'room_type_id' => $roomType->id,
                'number' => (string) $number,
            ]);
            Booking::factory()->create([
                'team_id' => $this->hotel->id,
                'guest_id' => $guest->id,
                'room_id' => $room->id,
                'status' => BookingStatus::Confirmed,
                'total' => $number * 100,
                'created_at' => $date.' 12:00:00',
            ]);
        }

        $outsideRangeGuest = Guest::factory()->create(['team_id' => $this->hotel->id]);
        $outsideRangeRoom = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $outsideRangeGuest->id,
            'room_id' => $outsideRangeRoom->id,
            'status' => BookingStatus::Confirmed,
            'created_at' => now()->subDay(),
        ]);

        $cancelledGuest = Guest::factory()->create(['team_id' => $this->hotel->id]);
        $cancelledRoom = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $cancelledGuest->id,
            'room_id' => $cancelledRoom->id,
            'status' => BookingStatus::Cancelled,
            'created_at' => $date.' 12:00:00',
        ]);

        $url = route('admin.reports.rooms-guests', [
            $this->hotel->slug,
            'from' => $date,
            'to' => $date,
        ]);

        $this->actingAs($this->manager)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/rooms-guests')
                ->where('from', $date)
                ->where('to', $date)
                ->where('guests.total', 26)
                ->where('guestTotals.bookings', 26)
                ->where('guestTotals.total', 35100)
                ->where('guests.per_page', 25)
                ->has('guests.data', 25)
                ->where('guests.data.0.name', 'Hotel Guest 26')
                ->where('guests.data.0.total', 2600)
                ->where('rooms.total', 26)
                ->where('roomTotals.bookings', 26)
                ->where('roomTotals.total', 35100)
                ->where('rooms.per_page', 25)
                ->has('rooms.data', 25)
                ->where('rooms.data.0.total', 2600)
                ->where('rooms.data.0.category', $roomType->name));

        $this->actingAs($this->manager)
            ->get($url.'&guests_page=2&rooms_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('guests.current_page', 2)
                ->has('guests.data', 1)
                ->where('guests.data.0.name', 'Hotel Guest 1')
                ->where('rooms.current_page', 2)
                ->has('rooms.data', 1)
                ->where('rooms.data.0.total', 100));

        $csv = $this->actingAs($this->manager)
            ->get(route('admin.reports.rooms-guests', [
                $this->hotel->slug,
                'from' => $date,
                'to' => $date,
                'export' => 'csv',
            ]));

        $csv->assertOk()->assertDownload("hotel-guest-room-sales-{$date}-to-{$date}.csv");
        $this->assertStringContainsString('Hotel Guest 1', $csv->streamedContent());
        $this->assertStringContainsString('Hotel Guest 26', $csv->streamedContent());
        $this->assertStringContainsString('26,"'.$roomType->name.'",1,2600', $csv->streamedContent());
        $this->assertStringContainsString('"Grand total",,26,35100', $csv->streamedContent());
        $this->assertStringContainsString('Sales by room', $csv->streamedContent());
    }

    public function test_restaurant_report_includes_order_and_menu_breakdowns(): void
    {
        $category = MenuCategory::factory()->create(['team_id' => $this->hotel->id, 'name' => 'Drinks']);
        $item = MenuItem::factory()->create(['team_id' => $this->hotel->id, 'category_id' => $category->id, 'name' => 'Cola', 'price' => 100]);
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Served,
            'total' => 200,
        ]);
        OrderItem::factory()->create(['team_id' => $this->hotel->id, 'order_id' => $order->id, 'menu_item_id' => $item->id, 'quantity' => 2, 'unit_price' => 100]);
        OrderPayment::create([
            'team_id' => $this->hotel->id,
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => 200,
            'received_by' => $this->manager->id,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/index')
                ->where('scope', 'restaurant')
                ->has('report.salesByCustomer', 0)
                ->has('report.salesByItems', 0)
                ->has('report.restaurantSalesByCategory')
                ->has('report.restaurantSalesByChannel')
                ->where('report.metrics.orders', fn ($value) => (int) $value >= 1));

        $this->actingAs($this->manager)
            ->get(route('admin.reports.customers', [$this->hotel->slug, 'days' => 7]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/customers')
                ->where('customers.data', fn ($rows) => collect($rows)->contains(
                    fn ($row) => $row['name'] === 'Walk-in customer' && $row['orders'] >= 1,
                )));
    }

    public function test_restaurant_item_sales_page_filters_by_date_and_paginates_items(): void
    {
        $category = MenuCategory::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Meals',
        ]);
        $date = now()->toDateString();

        foreach (range(1, 26) as $number) {
            $item = MenuItem::factory()->create([
                'team_id' => $this->hotel->id,
                'category_id' => $category->id,
                'name' => "Meal {$number}",
            ]);
            $order = Order::factory()->create([
                'team_id' => $this->hotel->id,
                'status' => OrderStatus::Served,
                'created_at' => $date.' 12:00:00',
            ]);
            OrderItem::factory()->create([
                'team_id' => $this->hotel->id,
                'order_id' => $order->id,
                'menu_item_id' => $item->id,
                'quantity' => 1,
                'unit_price' => 100,
            ]);
        }

        $outsideRangeItem = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'name' => 'Yesterday meal',
        ]);
        $outsideRangeOrder = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => OrderStatus::Served,
            'created_at' => now()->subDay(),
        ]);
        OrderItem::factory()->create([
            'team_id' => $this->hotel->id,
            'order_id' => $outsideRangeOrder->id,
            'menu_item_id' => $outsideRangeItem->id,
            'quantity' => 1,
            'unit_price' => 100,
        ]);

        $cancelledItem = MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'name' => 'Cancelled meal',
        ]);
        $cancelledOrder = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => OrderStatus::Cancelled,
            'created_at' => $date.' 12:00:00',
        ]);
        OrderItem::factory()->create([
            'team_id' => $this->hotel->id,
            'order_id' => $cancelledOrder->id,
            'menu_item_id' => $cancelledItem->id,
            'quantity' => 1,
            'unit_price' => 100,
        ]);

        $url = route('admin.reports.items', [
            $this->hotel->slug,
            'from' => $date,
            'to' => $date,
        ]);

        $this->actingAs($this->manager)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/items')
                ->where('from', $date)
                ->where('to', $date)
                ->where('items.total', 26)
                ->where('totals.qty', 26)
                ->where('totals.total', 2600)
                ->where('items.per_page', 25)
                ->has('items.data', 25)
                ->where('items.data', fn ($rows) => collect($rows)->every(
                    fn ($row) => str_starts_with($row['name'], 'Meal '),
                )));

        $this->actingAs($this->manager)
            ->get($url.'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.current_page', 2)
                ->has('items.data', 1)
                ->where('items.data.0.name', fn ($name) => str_starts_with($name, 'Meal ')));

        $csv = $this->actingAs($this->manager)
            ->get(route('admin.reports.items', [
                $this->hotel->slug,
                'from' => $date,
                'to' => $date,
                'export' => 'csv',
            ]));

        $csv->assertOk()->assertDownload("restaurant-item-sales-{$date}-to-{$date}.csv");
        $this->assertStringContainsString('Meal 1', $csv->streamedContent());
        $this->assertStringContainsString('Meal 26', $csv->streamedContent());
        $this->assertStringNotContainsString('Yesterday meal', $csv->streamedContent());
        $this->assertStringNotContainsString('Cancelled meal', $csv->streamedContent());
        $this->assertStringContainsString('"Grand total",,26,2600', $csv->streamedContent());
    }

    public function test_restaurant_customer_sales_page_filters_by_date_and_paginates_customers(): void
    {
        $date = now()->toDateString();

        foreach (range(1, 26) as $number) {
            $customer = Guest::factory()->create([
                'team_id' => $this->hotel->id,
                'full_name' => "Customer {$number}",
                'email' => "customer{$number}@example.test",
            ]);
            Order::factory()->create([
                'team_id' => $this->hotel->id,
                'guest_id' => $customer->id,
                'status' => OrderStatus::Served,
                'total' => $number * 100,
                'created_at' => $date.' 12:00:00',
            ]);
        }

        $outsideRangeCustomer = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Yesterday customer',
        ]);
        Order::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $outsideRangeCustomer->id,
            'status' => OrderStatus::Served,
            'created_at' => now()->subDay(),
        ]);

        $cancelledCustomer = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Cancelled customer',
        ]);
        Order::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $cancelledCustomer->id,
            'status' => OrderStatus::Cancelled,
            'created_at' => $date.' 12:00:00',
        ]);

        $url = route('admin.reports.customers', [
            $this->hotel->slug,
            'from' => $date,
            'to' => $date,
        ]);

        $this->actingAs($this->manager)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/customers')
                ->where('from', $date)
                ->where('to', $date)
                ->where('customers.total', 26)
                ->where('totals.orders', 26)
                ->where('totals.total', 35100)
                ->where('customers.per_page', 25)
                ->has('customers.data', 25)
                ->where('customers.data.0.name', 'Customer 26')
                ->where('customers.data', fn ($rows) => collect($rows)->every(
                    fn ($row) => str_starts_with($row['name'], 'Customer '),
                )));

        $this->actingAs($this->manager)
            ->get($url.'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customers.current_page', 2)
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Customer 1'));

        $csv = $this->actingAs($this->manager)
            ->get(route('admin.reports.customers', [
                $this->hotel->slug,
                'from' => $date,
                'to' => $date,
                'export' => 'csv',
            ]));

        $csv->assertOk()->assertDownload("restaurant-customer-sales-{$date}-to-{$date}.csv");
        $this->assertStringContainsString('Customer 1', $csv->streamedContent());
        $this->assertStringContainsString('Customer 26', $csv->streamedContent());
        $this->assertStringNotContainsString('Yesterday customer', $csv->streamedContent());
        $this->assertStringNotContainsString('Cancelled customer', $csv->streamedContent());
    }

    public function test_sales_breakdown_pages_can_export_excel_and_pdf(): void
    {
        $routes = [
            'admin.reports.rooms-guests',
            'admin.reports.customers',
            'admin.reports.items',
        ];

        foreach ($routes as $routeName) {
            foreach (['xlsx', 'pdf'] as $format) {
                $this->actingAs($this->manager)
                    ->get(route($routeName, [$this->hotel->slug, 'days' => 7, 'export' => $format]))
                    ->assertOk()
                    ->assertDownload();
            }
        }
    }

    public function test_report_print_routes_stream_the_same_pdf_inline(): void
    {
        $routes = [
            'admin.reports.index',
            'admin.reports.rooms-guests',
            'admin.reports.customers',
            'admin.reports.items',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($this->manager)
                ->get(route($routeName, [
                    $this->hotel->slug,
                    'days' => 7,
                    'export' => 'pdf',
                    'print' => 1,
                ]));

            $response->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');

            $this->assertStringStartsWith('%PDF', $response->getContent());
            $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        }
    }

    public function test_hotel_and_restaurant_revenue_are_kept_separate(): void
    {
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $room = Room::factory()->create(['team_id' => $this->hotel->id, 'room_type_id' => $roomType->id]);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'status' => BookingStatus::Confirmed,
            'total' => 500,
        ]);
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Served,
            'total' => 200,
        ]);

        Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'payable_type' => Booking::class,
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Paystack,
            'status' => PaymentStatus::Successful,
            'amount' => 500,
            'paid_at' => now(),
        ]);
        Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'payable_type' => Order::class,
            'payable_id' => $order->id,
            'provider' => PaymentProvider::Flutterwave,
            'status' => PaymentStatus::Successful,
            'amount' => 150,
            'paid_at' => now(),
        ]);
        OrderPayment::create([
            'team_id' => $this->hotel->id,
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => 50,
            'received_by' => $this->manager->id,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'hotel']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.metrics.revenue', fn ($value) => (float) $value === 500.0));

        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.metrics.revenue', fn ($value) => (float) $value === 200.0));
    }

    public function test_reports_can_export_csv(): void
    {
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $room = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
        ]);
        $guest = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Hotel export guest',
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'status' => BookingStatus::Confirmed,
            'total' => 500,
        ]);

        $response = $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 1]));

        $response->assertOk()->assertDownload();
        $this->assertStringContainsString('Hotel Report', $response->streamedContent());
        $this->assertStringContainsString('Sales by guest', $response->streamedContent());
        $this->assertStringContainsString('Sales by room', $response->streamedContent());
        $this->assertStringContainsString('Sales by room category', $response->streamedContent());
        $this->assertStringContainsString('Hotel export guest', $response->streamedContent());
        $this->assertStringContainsString('"Grand total",,1,500', $response->streamedContent());
    }

    public function test_restaurant_report_can_export_csv(): void
    {
        $customer = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Export customer',
        ]);
        Order::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $customer->id,
            'status' => OrderStatus::Served,
            'total' => 500,
        ]);

        $response = $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant', 'export' => 'csv']));

        $response->assertOk()->assertDownload(sprintf(
            'restaurant-report-%s-to-%s.csv',
            now()->subDays(6)->toDateString(),
            now()->toDateString(),
        ));
        $this->assertStringContainsString('Restaurant Report', $response->streamedContent());
        $this->assertStringContainsString('Sales by customer', $response->streamedContent());
        $this->assertStringContainsString('Sales by items', $response->streamedContent());
        $this->assertStringContainsString('Export customer', $response->streamedContent());
        $this->assertStringContainsString('"Grand total",,1,500', $response->streamedContent());
    }

    public function test_reports_can_export_excel(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 'xlsx']))
            ->assertOk()
            ->assertDownload();
    }

    public function test_restaurant_report_can_export_excel(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant', 'export' => 'xlsx']))
            ->assertOk()
            ->assertDownload();
    }

    public function test_reports_can_export_pdf(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 'pdf']))
            ->assertOk()
            ->assertDownload();
    }

    public function test_restaurant_report_can_export_pdf(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant', 'export' => 'pdf']))
            ->assertOk()
            ->assertDownload();
    }

    public function test_reports_require_permission(): void
    {
        $waiter = User::factory()->create();
        $waiter->teams()->attach($this->hotel, ['role' => TeamRole::Waiter->value]);

        $this->actingAs($waiter)
            ->get(route('admin.reports.index', $this->hotel->slug))
            ->assertForbidden();
    }
}
