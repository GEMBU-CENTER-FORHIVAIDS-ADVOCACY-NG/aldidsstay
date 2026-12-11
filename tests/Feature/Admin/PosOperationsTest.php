<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Enums\TeamRole;
use App\Models\AuditLog;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Models\TableReservation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    private User $cashier;

    private User $waiter;

    private User $kitchen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'POS Hotel',
            'slug' => 'pos-hotel',
        ]);

        $this->owner = $this->member(TeamRole::Owner, 'Owner');
        $this->cashier = $this->member(TeamRole::Cashier, 'Cashier');
        $this->waiter = $this->member(TeamRole::Waiter, 'Waiter');
        $this->kitchen = $this->member(TeamRole::Kitchen, 'Kitchen');

        hotelContext()->set($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_cashier_can_open_a_shift_and_waiter_cannot(): void
    {
        $this->actingAs($this->waiter)
            ->post(route('admin.pos.shifts.store', $this->hotel->slug), ['opening_float' => 500])
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.shifts.store', $this->hotel->slug), [
                'opening_float' => 500,
                'notes' => 'Morning shift',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pos_shifts', [
            'team_id' => $this->hotel->id,
            'cashier_id' => $this->cashier->id,
            'opening_float' => 500,
        ]);

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.shifts.store', $this->hotel->slug), ['opening_float' => 100])
            ->assertSessionHasErrors('shift');
    }

    public function test_pos_order_requires_an_open_shift_and_belongs_to_it(): void
    {
        $item = $this->menuItem(1500);

        $this->actingAs($this->cashier)
            ->post(route('admin.orders.store', $this->hotel->slug), $this->orderPayload($item))
            ->assertSessionHasErrors('channel');

        $shift = $this->openShift($this->cashier);

        $this->actingAs($this->cashier)
            ->post(route('admin.orders.store', $this->hotel->slug), $this->orderPayload($item, 2))
            ->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();

        $this->assertSame($shift->id, $order->shift_id);
        $this->assertSame(OrderChannel::Pos, $order->channel);
        $this->assertSame(3000.0, (float) $order->subtotal);
        $this->assertSame(3000.0, (float) $order->total);
        $this->assertSame($this->cashier->id, $order->waiter_id);
        $this->assertCount(1, $order->items);
    }

    public function test_pos_index_computes_live_table_statuses(): void
    {
        $shift = $this->openShift($this->cashier);

        $free = $this->table('A Free');
        $occupied = $this->table('B Occupied');
        $billing = $this->table('C Billing');
        $reserved = $this->table('D Reserved');

        Order::factory()->create([
            'team_id' => $this->hotel->id,
            'restaurant_table_id' => $occupied->id,
            'shift_id' => $shift->id,
            'status' => OrderStatus::Pending,
        ]);

        $paidOrder = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'restaurant_table_id' => $billing->id,
            'shift_id' => $shift->id,
            'status' => OrderStatus::Ready,
            'total' => 1200,
        ]);

        OrderPayment::create([
            'team_id' => $this->hotel->id,
            'order_id' => $paidOrder->id,
            'method' => 'cash',
            'amount' => 1200,
            'received_by' => $this->cashier->id,
            'paid_at' => now(),
        ]);

        TableReservation::create([
            'team_id' => $this->hotel->id,
            'restaurant_table_id' => $reserved->id,
            'contact_name' => 'Reserved Guest',
            'contact_phone' => '+2348010000000',
            'reservation_date' => today(),
            'reservation_time' => '19:00:00',
            'party_size' => 2,
            'status' => ReservationStatus::Confirmed,
        ]);

        $this->actingAs($this->cashier)
            ->get(route('admin.pos.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pos/index')
                ->where('tables', fn ($tables) => $tables->firstWhere('name', 'A Free')['status'] === 'free'
                    && $tables->firstWhere('name', 'B Occupied')['status'] === 'occupied'
                    && $tables->firstWhere('name', 'C Billing')['status'] === 'bill_requested'
                    && $tables->firstWhere('name', 'D Reserved')['status'] === 'reserved'));
    }

    public function test_pos_status_and_payment_actions_work_without_leaving_the_pos(): void
    {
        $shift = $this->openShift($this->cashier);
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'shift_id' => $shift->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Pending,
            'total' => 1000,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.pos.orders.status', [$this->hotel->slug, $order->id]), ['status' => OrderStatus::Preparing->value])
            ->assertRedirect();

        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.orders.payments', [$this->hotel->slug, $order->id]), [
                'method' => 'cash',
                'amount' => 1200,
            ])
            ->assertRedirect();

        $this->assertSame(1000.0, (float) $order->payments()->sum('amount'));
        $this->assertTrue($order->fresh()->isFullyPaid());

        $audit = AuditLog::query()
            ->where('action', 'orders.payment_taken')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(200.0, (float) $audit->meta['change']);
    }

    public function test_kitchen_board_and_ticket_are_available_to_kitchen_staff(): void
    {
        $shift = $this->openShift($this->cashier);
        $item = $this->menuItem(800);
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'shift_id' => $shift->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Pending,
            'total' => 800,
        ]);

        OrderItem::create([
            'team_id' => $this->hotel->id,
            'order_id' => $order->id,
            'menu_item_id' => $item->id,
            'quantity' => 1,
            'unit_price' => 800,
        ]);

        $this->actingAs($this->kitchen)
            ->get(route('admin.pos.kitchen', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pos/kitchen')
                ->where('orders.pending.data.0.number', $order->order_number)
                ->where('orders.pending.data.0.items.0.name', $item->name)
                ->where('orders.pending.total', 1));

        $this->actingAs($this->kitchen)
            ->get(route('admin.pos.orders.ticket', [$this->hotel->slug, $order->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pos/ticket')
                ->where('order.number', $order->order_number));
    }

    public function test_z_report_and_csv_export_include_shift_breakdown(): void
    {
        $shift = $this->openShift($this->cashier);
        $item = $this->menuItem(500);
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'shift_id' => $shift->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Served,
            'total' => 1000,
        ]);

        OrderItem::create([
            'team_id' => $this->hotel->id,
            'order_id' => $order->id,
            'menu_item_id' => $item->id,
            'quantity' => 2,
            'unit_price' => 500,
        ]);

        OrderPayment::create([
            'team_id' => $this->hotel->id,
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => 1000,
            'received_by' => $this->cashier->id,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.shifts.cash-movements', [$this->hotel->slug, $shift->id]), [
                'type' => 'in',
                'amount' => 50,
                'reason' => 'Float top-up',
            ])
            ->assertRedirect();

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.shifts.close', [$this->hotel->slug, $shift->id]), ['counted_cash' => 1550])
            ->assertRedirect();

        $this->actingAs($this->cashier)
            ->get(route('admin.pos.shifts.report', [$this->hotel->slug, $shift->id, 'type' => 'z']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pos/report')
                ->where('report.type', 'Z')
                ->where('report.sales', 1000)
                ->where('report.byMethod.0.total', 1000)
                ->where('report.byCategory.0.quantity', 2)
                ->where('report.byItem.0.label', $item->name)
                ->where('report.byItem.0.total', 1000)
                ->where('report.expectedCash', 2050)
                ->where('report.variance', -500));

        $response = $this->actingAs($this->cashier)
            ->get(route('admin.pos.shifts.report', [$this->hotel->slug, $shift->id, 'type' => 'z', 'export' => 1]))
            ->assertOk();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('POS Z report', $csv);
        $this->assertStringContainsString('"Grand total sales",1000', $csv);
        $this->assertStringContainsString('"Payment method","Grand total",,1000', $csv);
        $this->assertStringContainsString('Category,"Grand total",2,1000', $csv);
        $this->assertStringContainsString('"Menu item","Grand total",2,1000', $csv);
        $this->assertStringContainsString('"Cash movement","Net movement",,50', $csv);
        $this->assertStringContainsString($item->name, $csv);
        $this->assertStringContainsString('Float top-up', $csv);
    }

    public function test_pos_shift_print_route_streams_an_inline_pdf(): void
    {
        $shift = $this->openShift($this->cashier);

        $response = $this->actingAs($this->cashier)
            ->get(route('admin.pos.shifts.report', [
                $this->hotel->slug,
                $shift->id,
                'type' => 'z',
                'export' => 'pdf',
                'print' => 1,
            ]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
    }

    public function test_report_excludes_cancelled_orders_and_post_close_payments(): void
    {
        $shift = $this->openShift($this->cashier);

        $paidOrder = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'shift_id' => $shift->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Served,
            'total' => 500,
        ]);

        $cancelledOrder = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'shift_id' => $shift->id,
            'channel' => OrderChannel::Pos,
            'status' => OrderStatus::Cancelled,
            'total' => 200,
        ]);

        foreach ([[$paidOrder, 500], [$cancelledOrder, 200]] as [$order, $amount]) {
            OrderPayment::create([
                'team_id' => $this->hotel->id,
                'order_id' => $order->id,
                'method' => 'cash',
                'amount' => $amount,
                'received_by' => $this->cashier->id,
                'paid_at' => now(),
            ]);
        }

        $this->actingAs($this->cashier)
            ->post(route('admin.pos.shifts.close', [$this->hotel->slug, $shift->id]), ['counted_cash' => 1500])
            ->assertRedirect();

        OrderPayment::create([
            'team_id' => $this->hotel->id,
            'order_id' => $paidOrder->id,
            'method' => 'cash',
            'amount' => 1000,
            'received_by' => $this->cashier->id,
            'paid_at' => $shift->fresh()->closed_at->copy()->addMinute(),
        ]);

        $this->actingAs($this->cashier)
            ->get(route('admin.pos.shifts.report', [$this->hotel->slug, $shift->id, 'type' => 'z']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pos/report')
                ->where('report.sales', 500)
                ->where('report.byMethod', fn ($methods) => $methods->count() === 1
                    && (float) $methods->first()['total'] === 500.0)
                ->where('report.expectedCash', 1500)
                ->where('report.variance', 0));
    }

    public function test_orders_can_be_transferred_merged_split_and_voided(): void
    {
        $this->openShift($this->cashier);
        $item = $this->menuItem(1000);
        $tableA = $this->table('Merge A');
        $tableB = $this->table('Merge B');

        $this->actingAs($this->cashier)
            ->post(route('admin.orders.store', $this->hotel->slug), [
                ...$this->orderPayload($item, 2),
                'restaurant_table_id' => $tableA->id,
            ])->assertRedirect();
        $first = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->cashier)
            ->post(route('admin.orders.store', $this->hotel->slug), [
                ...$this->orderPayload($item, 1),
                'restaurant_table_id' => $tableB->id,
            ])->assertRedirect();
        $second = Order::query()->whereKeyNot($first->id)->latest('id')->firstOrFail();

        // Transfer the second order onto table A would clash after merge, so
        // first merge it into the first order, then transfer the combined
        // order to a free table.
        $this->actingAs($this->cashier)
            ->post(route('admin.pos.orders.merge', [$this->hotel->slug, $first->id]), [
                'source_order_id' => $second->id,
            ])->assertRedirect();

        $this->assertDatabaseMissing('orders', ['id' => $second->id]);
        $this->assertEquals(3000, (float) $first->fresh()->subtotal);
        $this->assertCount(2, $first->fresh()->items);

        $tableC = $this->table('Merge C');
        $this->actingAs($this->cashier)
            ->post(route('admin.pos.orders.transfer-table', [$this->hotel->slug, $first->id]), [
                'restaurant_table_id' => $tableC->id,
            ])->assertRedirect();
        $this->assertSame($tableC->id, (int) $first->fresh()->restaurant_table_id);

        // Split one unit off into its own bill.
        $line = $first->fresh()->items()->firstOrFail();
        $this->actingAs($this->cashier)
            ->post(route('admin.pos.orders.split', [$this->hotel->slug, $first->id]), [
                'items' => [['order_item_id' => $line->id, 'quantity' => 1]],
            ])->assertRedirect();

        $split = Order::query()->whereKeyNot($first->id)->latest('id')->firstOrFail();
        $this->assertEquals(1000, (float) $split->subtotal);
        $this->assertEquals(2000, (float) $first->fresh()->subtotal);

        // A waiter cannot void items (manager/owner permission required),
        // but the owner can, with a reason.
        $this->actingAs($this->waiter)
            ->post(route('admin.pos.orders.items.void', [$this->hotel->slug, $first->id, $line->id]), [
                'reason' => 'Guest changed their mind',
            ])->assertForbidden();

        $this->actingAs($this->owner)
            ->post(route('admin.pos.orders.items.void', [$this->hotel->slug, $first->id, $line->id]), [
                'reason' => 'Guest changed their mind',
            ])->assertRedirect();

        $this->assertNull($line->fresh());
        $this->assertEquals(1000, (float) $first->fresh()->subtotal);
    }

    private function member(TeamRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->teams()->attach($this->hotel, ['role' => $role->value]);

        return $user;
    }

    private function menuItem(int $price): MenuItem
    {
        $category = MenuCategory::factory()->create(['team_id' => $this->hotel->id]);

        return MenuItem::factory()->create([
            'team_id' => $this->hotel->id,
            'category_id' => $category->id,
            'price' => $price,
        ]);
    }

    private function table(string $name): RestaurantTable
    {
        return RestaurantTable::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => $name,
        ]);
    }

    private function openShift(User $cashier): PosShift
    {
        $this->actingAs($cashier)
            ->post(route('admin.pos.shifts.store', $this->hotel->slug), ['opening_float' => 1000])
            ->assertRedirect();

        return PosShift::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function orderPayload(MenuItem $item, int $quantity = 1): array
    {
        return [
            'type' => 'dine_in',
            'channel' => 'pos',
            'notes' => null,
            'discount' => 0,
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => $quantity, 'notes' => null],
            ],
        ];
    }
}
