<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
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
                ->where('report.bookingsBySource', fn ($rows) => collect($rows)->contains(fn ($r) => $r['source'] === 'Online' && $r['count'] === 1)));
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
                ->has('report.salesByHour', 24)
                ->has('report.restaurantSalesByCategory')
                ->has('report.restaurantSalesByChannel')
                ->where('report.topMenuItems.0.name', 'Cola')
                ->where('report.metrics.orders', fn ($value) => (int) $value >= 1));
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
        $response = $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 1]));

        $response->assertOk()->assertDownload();
        $this->assertStringContainsString('Hotel Report', $response->streamedContent());
    }

    public function test_restaurant_report_can_export_csv(): void
    {
        $response = $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'scope' => 'restaurant', 'export' => 'csv']));

        $response->assertOk()->assertDownload(sprintf(
            'restaurant-report-%s-to-%s.csv',
            now()->subDays(6)->toDateString(),
            now()->toDateString(),
        ));
        $this->assertStringContainsString('Restaurant Report', $response->streamedContent());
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
