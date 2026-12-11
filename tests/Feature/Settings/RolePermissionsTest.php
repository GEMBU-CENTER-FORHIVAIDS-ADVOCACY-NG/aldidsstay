<?php

namespace Tests\Feature\Settings;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Roles\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    private User $manager;

    private User $waiter;

    private User $receptionist;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['name' => 'Roles Hotel', 'slug' => 'roles-hotel']);
        $this->owner = $this->member(TeamRole::Owner, 'Owner');
        $this->manager = $this->member(TeamRole::Manager, 'Manager');
        $this->waiter = $this->member(TeamRole::Waiter, 'Waiter');
        $this->receptionist = $this->member(TeamRole::Receptionist, 'Receptionist');
        hotelContext()->set($this->hotel);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    private function member(TeamRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->teams()->attach($this->hotel, ['role' => $role->value]);

        return $user;
    }

    public function test_owner_can_open_roles_page_with_default_matrix(): void
    {
        $this->actingAs($this->owner)
            ->get(route('settings.roles.edit', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/roles')
                ->where('team.slug', 'roles-hotel')
                ->has('roles', 7)
                ->has('allPermissions')
                ->where('roles.0.value', 'owner')
                ->where('roles.0.locked', true));
    }

    public function test_receptionist_cannot_open_or_save_role_permissions(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('settings.roles.edit', $this->hotel->slug))
            ->assertForbidden();

        $this->actingAs($this->receptionist)
            ->put(route('settings.roles.update', $this->hotel->slug), [
                'roles' => [['role' => 'waiter', 'permissions' => ['report:view']]],
            ])->assertForbidden();
    }

    public function test_permission_overrides_take_effect_immediately_and_are_hotel_scoped(): void
    {
        // Waiter starts without report access.
        $this->actingAs($this->waiter)
            ->get(route('admin.reports.index', $this->hotel->slug))
            ->assertForbidden();

        $defaults = app(RolePermissions::class)->defaults();

        $managerPermissions = array_values(array_diff($defaults['manager'], ['wallet:manage']));

        $this->actingAs($this->owner)
            ->put(route('settings.roles.update', $this->hotel->slug), [
                'roles' => [
                    ['role' => 'manager', 'permissions' => $managerPermissions],
                    ['role' => 'waiter', 'permissions' => ['order:take', 'report:view']],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($this->waiter->hasHotelPermission(TeamPermission::ViewReports, $this->hotel));
        $this->assertFalse($this->manager->hasHotelPermission(TeamPermission::ManageWallet, $this->hotel));

        $this->actingAs($this->waiter)
            ->get(route('admin.reports.index', $this->hotel->slug))
            ->assertOk();

        $wallet = Wallet::factory()->create(['team_id' => $this->hotel->id]);
        $this->actingAs($this->manager)
            ->post(route('admin.wallets.adjust', [$this->hotel->slug, $wallet->id]), [
                'direction' => 'credit',
                'amount' => 100,
                'reason' => 'Test adjustment',
            ])->assertForbidden();

        // The same waiter role at another hotel keeps the defaults.
        $otherHotel = Team::factory()->create(['slug' => 'other-roles-hotel']);
        $this->waiter->teams()->attach($otherHotel, ['role' => TeamRole::Waiter->value]);
        $this->assertFalse($this->waiter->hasHotelPermission(TeamPermission::ViewReports, $otherHotel));
    }

    public function test_reset_restores_default_permissions_for_a_role(): void
    {
        $this->actingAs($this->owner)
            ->put(route('settings.roles.update', $this->hotel->slug), [
                'roles' => [
                    ['role' => 'waiter', 'permissions' => ['order:take', 'report:view', 'wallet:manage']],
                ],
            ])->assertSessionHasNoErrors();

        $this->assertTrue($this->waiter->hasHotelPermission(TeamPermission::ViewReports, $this->hotel));

        $this->actingAs($this->owner)
            ->post(route('settings.roles.reset', $this->hotel->slug), ['role' => 'waiter'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($this->waiter->hasHotelPermission(TeamPermission::ViewReports, $this->hotel));
        $this->assertTrue($this->waiter->hasHotelPermission(TeamPermission::TakeOrders, $this->hotel));
        $this->assertDatabaseMissing('settings', [
            'team_id' => $this->hotel->id,
            'key' => 'roles.permissions.waiter',
        ]);
    }

    public function test_hotel_and_restaurant_payment_permissions_are_separate(): void
    {
        hotelContext()->set($this->hotel);
        $cashier = $this->member(TeamRole::Cashier, 'Cashier');

        // Defaults: receptionist takes hotel payments only, cashier
        // restaurant payments only, manager both, waiter neither.
        $this->assertTrue($this->receptionist->hasHotelPermission(TeamPermission::TakeHotelPayments, $this->hotel));
        $this->assertFalse($this->receptionist->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $this->hotel));
        $this->assertTrue($cashier->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $this->hotel));
        $this->assertFalse($cashier->hasHotelPermission(TeamPermission::TakeHotelPayments, $this->hotel));
        $this->assertTrue($this->manager->hasHotelPermission(TeamPermission::TakeHotelPayments, $this->hotel));
        $this->assertTrue($this->manager->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $this->hotel));
        $this->assertFalse($this->waiter->hasHotelPermission(TeamPermission::TakeHotelPayments, $this->hotel));
        $this->assertFalse($this->waiter->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $this->hotel));

        // Legacy `payment:take` overrides map to both successors.
        Setting::put('roles.permissions.waiter', ['payment:take']);
        Cache::forget(hotelCacheKey('roles:permissions', $this->hotel));
        $this->assertTrue($this->waiter->hasHotelPermission(TeamPermission::TakeHotelPayments, $this->hotel));
        $this->assertTrue($this->waiter->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $this->hotel));

        // HTTP enforcement: receptionist cannot take a restaurant payment,
        // cashier can; cashier cannot record a booking folio payment,
        // receptionist can.
        $order = Order::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => OrderStatus::Pending,
            'subtotal' => 1000,
            'total' => 1000,
        ]);

        $this->actingAs($this->receptionist)
            ->post(route('admin.orders.payments.store', [$this->hotel->slug, $order->id]), [
                'method' => 'cash',
                'amount' => 1000,
            ])->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('admin.orders.payments.store', [$this->hotel->slug, $order->id]), [
                'method' => 'cash',
                'amount' => 1000,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
            'status' => BookingStatus::Pending,
        ]);

        $this->actingAs($cashier)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Cash->value,
                'amount' => 40000,
            ])->assertForbidden();

        $this->actingAs($this->receptionist)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Cash->value,
                'amount' => 40000,
            ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
