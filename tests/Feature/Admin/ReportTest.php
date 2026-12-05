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

    public function test_reports_page_includes_sources_occupancy_and_restaurant_breakdowns(): void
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

        Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'status' => PaymentStatus::Successful,
            'amount' => 1000,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/index')
                ->has('bookingsBySource')
                ->has('occupancySeries', 7)
                ->has('restaurantSalesByCategory')
                ->has('restaurantSalesByChannel')
                ->where('bookingsBySource', fn ($rows) => collect($rows)->contains(fn ($r) => $r['source'] === 'Online' && $r['count'] === 1))
                ->where('topMenuItems.0.name', 'Cola'));
    }

    public function test_reports_can_export_csv(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 1]))
            ->assertOk()
            ->assertDownload();
    }

    public function test_reports_can_export_excel(): void
    {
        $this->actingAs($this->manager)
            ->get(route('admin.reports.index', [$this->hotel->slug, 'days' => 7, 'export' => 'xlsx']))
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

    public function test_reports_require_permission(): void
    {
        $waiter = User::factory()->create();
        $waiter->teams()->attach($this->hotel, ['role' => TeamRole::Waiter->value]);

        $this->actingAs($waiter)
            ->get(route('admin.reports.index', $this->hotel->slug))
            ->assertForbidden();
    }
}
