<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();
        parent::tearDown();
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this
            ->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_hotel_dashboard_includes_revenue_kpis_and_seven_day_charts(): void
    {
        $now = Carbon::parse('2026-03-15 12:00:00');
        $this->travelTo($now);

        $hotel = Team::factory()->create();
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($hotel);

        $todayBooking = Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Confirmed,
            'created_at' => $now->copy()->setTime(10, 0),
        ]);
        $recentBooking = Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::CheckedIn,
            'created_at' => $now->copy()->subDays(3),
        ]);
        Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Pending,
            'created_at' => $now->copy()->subDays(2),
        ]);
        Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Cancelled,
            'created_at' => $now->copy()->subDay(),
        ]);
        $olderBooking = Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Confirmed,
            'created_at' => $now->copy()->subDays(8),
        ]);

        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $todayBooking->getMorphClass(),
            'payable_id' => $todayBooking->id,
            'amount' => 400,
            'paid_at' => $now->copy()->setTime(11, 0),
        ]);
        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $recentBooking->getMorphClass(),
            'payable_id' => $recentBooking->id,
            'amount' => 200,
            'paid_at' => $now->copy()->subDays(3),
        ]);
        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $olderBooking->getMorphClass(),
            'payable_id' => $olderBooking->id,
            'amount' => 50,
            'paid_at' => $now->copy()->subDays(8),
        ]);
        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $todayBooking->getMorphClass(),
            'payable_id' => $todayBooking->id,
            'amount' => 900,
            'status' => PaymentStatus::Failed,
            'paid_at' => $now->copy()->setTime(11, 30),
        ]);

        $this->actingAs($manager)
            ->get(route('dashboard', ['current_team' => $hotel->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('metrics.revenueToday', 400)
                ->where('metrics.revenueThisWeek', 600)
                ->where('metrics.revenueThisMonth', 650)
                ->where('metrics.bookingsThisWeek', 3)
                ->where('metrics.bookingsThisMonth', 4)
                ->where('metrics.pendingBookings', 1)
                ->has('revenueTrend', 7)
                ->where('revenueTrend.6.date', '2026-03-15')
                ->where('revenueTrend.6.revenue', 400)
                ->where('revenueTrend.3.revenue', 200)
                ->where('bookingStatusBreakdown', fn ($statuses) => collect($statuses)->contains(
                    fn ($status) => $status['status'] === BookingStatus::Cancelled->value && $status['count'] === 1,
                )),
            );
    }

    public function test_hotel_dashboard_lists_guests_due_to_check_out_including_overdue(): void
    {
        $hotel = Team::factory()->create();
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($hotel);

        $dueGuest = Guest::factory()->create(['team_id' => $hotel->id, 'full_name' => 'Due Today Guest']);
        $overdueGuest = Guest::factory()->create(['team_id' => $hotel->id, 'full_name' => 'Overdue Guest']);

        Booking::factory()->create([
            'team_id' => $hotel->id,
            'guest_id' => $dueGuest->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDay(),
            'check_out' => today(),
        ]);
        Booking::factory()->create([
            'team_id' => $hotel->id,
            'guest_id' => $overdueGuest->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDays(3),
            'check_out' => today()->subDay(),
        ]);
        Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today(),
            'check_out' => today()->addDays(2),
        ]);
        Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Confirmed,
            'check_in' => today(),
            'check_out' => today(),
        ]);

        $this->actingAs($manager)
            ->get(route('dashboard', $hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('metrics.dueCheckouts', 2)
                ->where('metrics.overdueCheckouts', 1)
                ->has('dueCheckouts', 2)
                ->where('dueCheckouts.0.guestName', 'Overdue Guest')
                ->where('dueCheckouts.0.isOverdue', true)
                ->where('dueCheckouts.1.guestName', 'Due Today Guest')
                ->where('dueCheckouts.1.isOverdue', false));
    }

    public function test_restaurant_dashboard_shows_restaurant_metrics_and_recent_orders(): void
    {
        $hotel = Team::factory()->create();
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($hotel);

        Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Pending,
            'total' => 1000,
        ]);
        Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Served,
            'total' => 2000,
        ]);
        Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Cancelled,
            'total' => 3000,
        ]);

        $this->actingAs($manager)
            ->get(route('restaurant-dashboard', ['current_team' => $hotel->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('restaurant-dashboard')
                ->where('metrics.ordersToday', 2)
                ->where('metrics.servedToday', 1)
                ->where('metrics.pendingOrders', 1)
                ->where('metrics.activeTables', 1)
                ->where('metrics.averageOrder', 1500)
                ->has('recentOrders', 3)
                ->has('topItems', 0),
            );
    }

    public function test_restaurant_dashboard_includes_revenue_kpis_and_seven_day_charts(): void
    {
        $now = Carbon::parse('2026-03-15 12:00:00');
        $this->travelTo($now);

        $hotel = Team::factory()->create();
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($hotel);

        $todayOrder = Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Pending,
            'created_at' => $now->copy()->setTime(10, 0),
            'total' => 1000,
        ]);
        $recentOrder = Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Served,
            'created_at' => $now->copy()->subDays(3),
            'total' => 2000,
        ]);
        $olderOrder = Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Served,
            'created_at' => $now->copy()->subDays(8),
            'total' => 3000,
        ]);
        Order::factory()->create([
            'team_id' => $hotel->id,
            'status' => OrderStatus::Cancelled,
            'created_at' => $now->copy()->subDay(),
            'total' => 4000,
        ]);

        OrderPayment::create([
            'team_id' => $hotel->id,
            'order_id' => $todayOrder->id,
            'method' => 'cash',
            'amount' => 400,
            'paid_at' => $now->copy()->setTime(11, 0),
        ]);
        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $recentOrder->getMorphClass(),
            'payable_id' => $recentOrder->id,
            'amount' => 200,
            'status' => PaymentStatus::Successful,
            'paid_at' => $now->copy()->subDays(2),
        ]);
        Payment::factory()->create([
            'team_id' => $hotel->id,
            'payable_type' => $olderOrder->getMorphClass(),
            'payable_id' => $olderOrder->id,
            'amount' => 50,
            'status' => PaymentStatus::Successful,
            'paid_at' => $now->copy()->subDays(8),
        ]);

        $this->actingAs($manager)
            ->get(route('restaurant-dashboard', ['current_team' => $hotel->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('restaurant-dashboard')
                ->where('metrics.revenueToday', 400)
                ->where('metrics.revenueThisWeek', 600)
                ->where('metrics.revenueThisMonth', 650)
                ->where('metrics.ordersThisWeek', 2)
                ->where('metrics.ordersThisMonth', 3)
                ->has('revenueTrend', 7)
                ->where('revenueTrend.6.date', '2026-03-15')
                ->where('revenueTrend.6.revenue', 400)
                ->where('revenueTrend.4.revenue', 200)
                ->where('orderStatusBreakdown', fn ($statuses) => collect($statuses)->contains(
                    fn ($status) => $status['status'] === OrderStatus::Cancelled->value && $status['count'] === 1,
                )),
            );
    }

    public function test_dashboard_includes_pending_invitations_for_the_authenticated_user()
    {
        $owner = User::factory()->create(['name' => 'Taylor Otwell']);
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $team = Team::factory()->create(['name' => 'Laravel Team']);

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 1)
            ->where('pendingInvitations.0.code', $invitation->code)
            ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
            ->where('pendingInvitations.0.team.name', 'Laravel Team')
            ->where('pendingInvitations.0.team.slug', $team->slug)
            ->missing('pendingInvitations.0.teamName'),
        );
    }

    public function test_dashboard_does_not_include_accepted_invitations()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        TeamInvitation::factory()->accepted()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );
    }

    public function test_dashboard_excludes_expired_invitations_without_deleting_them()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->expired()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );

        $this->assertDatabaseHas('team_invitations', [
            'id' => $invitation->id,
        ]);
    }

    public function test_dashboard_does_not_include_or_delete_other_users_invitations()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->expired()->create([
            'team_id' => $team->id,
            'email' => 'someone@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );

        $this->assertDatabaseHas('team_invitations', [
            'id' => $invitation->id,
        ]);
    }

    public function test_authenticated_users_can_visit_the_restaurant_dashboard(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(['slug' => 'restaurant-dash-hotel']);
        $user->teams()->attach($team, ['role' => TeamRole::Manager->value]);

        $response = $this
            ->actingAs($user)
            ->get(route('restaurant-dashboard', $team->slug));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('restaurant-dashboard')
            ->has('metrics')
            ->has('recentOrders')
            ->has('topItems'));
    }
}
