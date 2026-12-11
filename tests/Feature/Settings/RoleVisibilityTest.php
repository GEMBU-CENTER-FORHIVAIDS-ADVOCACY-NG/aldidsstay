<?php

namespace Tests\Feature\Settings;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RoleVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Visibility Hotel',
            'slug' => 'visibility-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        hotelContext()->set($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    /** @return array<string, string> page key => URL */
    private function pages(): array
    {
        $slug = $this->hotel->slug;

        return [
            'dashboard' => route('dashboard', $slug),
            'frontDesk' => route('front-desk.index', $slug),
            'bookings' => route('admin.bookings.index', $slug),
            'rooms' => route('admin.rooms.index', $slug),
            'menuItems' => route('admin.menu-items.index', $slug),
            'pos' => route('admin.pos.index', $slug),
            'kitchen' => route('admin.pos.kitchen', $slug),
            'reports' => route('admin.reports.index', $slug),
            'wallets' => route('admin.wallets.index', $slug),
            'guests' => route('admin.guests.index', $slug),
            'housekeeping' => route('admin.housekeeping.index', $slug),
            'staff' => route('settings.staff.index', $slug),
            'roles' => route('settings.roles.edit', $slug),
            'teamsEdit' => route('teams.edit', $slug),
            'portfolio' => route('portfolio'),
            'reservations' => route('admin.reservations.index', $slug),
            'orders' => route('admin.orders.index', $slug),
            'payments' => route('admin.payments.index', $slug),
        ];
    }

    private function member(TeamRole $role): User
    {
        $user = User::factory()->create();
        $user->teams()->attach($this->hotel, ['role' => $role->value]);
        $user->switchTeam($this->hotel);

        return $user;
    }

    /**
     * Assert each page is either ok (200), forbidden (403) or a redirect
     * to the given path fragment for this role.
     *
     * @param  array<string, int|string>  $expectations  page => 200|403|'/pos'|'/pos/kitchen'
     */
    private function assertVisibility(User $user, array $expectations): void
    {
        $pages = $this->pages();

        foreach ($expectations as $page => $expected) {
            $response = $this->actingAs($user)->get($pages[$page]);

            if (is_int($expected)) {
                $response->assertStatus($expected);
            } else {
                $this->assertStringContainsString($expected, (string) $response->headers->get('Location'), $page);
                $response->assertRedirect();
            }
        }
    }

    public function test_owner_and_manager_see_management_area_except_portfolio_is_owner_only(): void
    {
        $owner = $this->member(TeamRole::Owner);
        $this->assertVisibility($owner, [
            'dashboard' => 200, 'frontDesk' => 200, 'bookings' => 200, 'rooms' => 200,
            'menuItems' => 200, 'pos' => 200, 'kitchen' => 200, 'reports' => 200,
            'wallets' => 200, 'guests' => 200, 'housekeeping' => 200, 'staff' => 200,
            'roles' => 200, 'teamsEdit' => 200, 'portfolio' => 200,
            'reservations' => 200, 'orders' => 200, 'payments' => 200,
        ]);

        $manager = $this->member(TeamRole::Manager);
        $this->assertVisibility($manager, [
            'dashboard' => 200, 'frontDesk' => 200, 'bookings' => 200, 'rooms' => 200,
            'menuItems' => 200, 'pos' => 200, 'kitchen' => 200, 'reports' => 200,
            'wallets' => 200, 'guests' => 200, 'housekeeping' => 200, 'staff' => 200,
            'roles' => 200, 'teamsEdit' => 200, 'portfolio' => 403,
            'reservations' => 200, 'orders' => 200, 'payments' => 200,
        ]);
    }

    public function test_receptionist_only_sees_front_desk_world(): void
    {
        $receptionist = $this->member(TeamRole::Receptionist);

        $this->assertVisibility($receptionist, [
            'dashboard' => 200, 'frontDesk' => 200, 'bookings' => 200, 'rooms' => 403,
            'menuItems' => 403, 'pos' => 403, 'kitchen' => 403, 'reports' => 200,
            'wallets' => 200, 'guests' => 200, 'housekeeping' => 200, 'staff' => 403,
            'roles' => 403, 'teamsEdit' => 403, 'portfolio' => 403,
            'reservations' => 200, 'orders' => 200, 'payments' => 200,
        ]);
    }

    public function test_waiter_and_kitchen_land_on_their_own_screens(): void
    {
        $waiter = $this->member(TeamRole::Waiter);
        $this->assertVisibility($waiter, [
            'dashboard' => '/pos', 'frontDesk' => 403, 'bookings' => 403, 'rooms' => 403,
            'menuItems' => 403, 'pos' => 200, 'kitchen' => 200, 'reports' => 403,
            'wallets' => 403, 'guests' => 403, 'housekeeping' => 403, 'staff' => 403,
            'roles' => 403, 'teamsEdit' => 403, 'portfolio' => 403,
            'reservations' => 200, 'orders' => 200, 'payments' => 403,
        ]);

        $kitchen = $this->member(TeamRole::Kitchen);
        $this->assertVisibility($kitchen, [
            'dashboard' => '/pos/kitchen', 'frontDesk' => 403, 'bookings' => 403, 'rooms' => 403,
            'menuItems' => 403, 'pos' => 403, 'kitchen' => 200, 'reports' => 403,
            'wallets' => 403, 'guests' => 403, 'housekeeping' => 403, 'staff' => 403,
            'roles' => 403, 'teamsEdit' => 403, 'portfolio' => 403,
            'reservations' => 403, 'orders' => 200, 'payments' => 403,
        ]);
    }

    public function test_housekeeper_only_sees_rooms_that_need_cleaning(): void
    {
        $housekeeper = $this->member(TeamRole::Housekeeping);

        $this->assertVisibility($housekeeper, [
            'dashboard' => '/housekeeping', 'frontDesk' => 403, 'bookings' => 403, 'rooms' => 403,
            'menuItems' => 403, 'pos' => 403, 'kitchen' => 403, 'reports' => 403,
            'wallets' => 403, 'guests' => 403, 'housekeeping' => 200, 'staff' => 403,
            'roles' => 403, 'teamsEdit' => 403, 'portfolio' => 403,
            'reservations' => 403, 'orders' => 403, 'payments' => 403,
        ]);
    }

    public function test_cashier_sees_money_screens_but_not_configuration(): void
    {
        $cashier = $this->member(TeamRole::Cashier);

        $this->assertVisibility($cashier, [
            'dashboard' => 200, 'frontDesk' => 200, 'bookings' => 200, 'rooms' => 403,
            'menuItems' => 403, 'pos' => 200, 'kitchen' => 200, 'reports' => 200,
            'wallets' => 200, 'guests' => 200, 'housekeeping' => 403, 'staff' => 403,
            'roles' => 403, 'teamsEdit' => 403, 'portfolio' => 403,
            'reservations' => 200, 'orders' => 200, 'payments' => 200,
        ]);
    }
}
