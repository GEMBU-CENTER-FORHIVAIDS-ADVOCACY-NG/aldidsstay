<?php

namespace Tests\Feature\Site;

use App\Enums\TeamRole;
use App\Enums\WalletAdjustmentStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletWithdrawalStatus;
use App\Models\LoyaltyAccount;
use App\Models\MenuCategory;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\WalletAdjustment;
use App\Models\WalletWithdrawal;
use App\Services\Loyalty\LoyaltyService;
use App\Services\PriceCalculator;
use App\Services\Wallets\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LoyaltyAndWalletExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Extras Hotel',
            'slug' => 'extras-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        $this->guest = User::factory()->create(['email' => 'loyal@example.com']);
        hotelContext()->set($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_loyalty_points_earn_idempotently_and_redeem_into_the_wallet(): void
    {
        $loyalty = app(LoyaltyService::class);
        $wallets = app(WalletService::class);
        $wallet = $wallets->walletForUser($this->hotel, $this->guest);

        $first = $loyalty->earn($this->hotel, $this->guest, null, null, 500_000, 'LOYALTY-TEST-1');
        $repeat = $loyalty->earn($this->hotel, $this->guest, null, null, 500_000, 'LOYALTY-TEST-1');

        $this->assertNotNull($first);
        $this->assertSame($first->id, $repeat?->id);
        // ₦5,000 at 1 point per ₦100 = 50 points.
        $this->assertSame(50, (int) LoyaltyAccount::firstOrFail()->points_balance);

        Setting::put('loyalty.min_redeem_points', 50);
        $account = LoyaltyAccount::firstOrFail();
        $loyalty->redeemToWallet($account, 50, $wallet, 'REDEEM-TEST-1', $this->guest);

        $this->assertSame(0, (int) $account->fresh()->points_balance);
        // 50 points × ₦1 = ₦50.00 credited.
        $this->assertEquals('50.00', (string) $wallet->fresh()->balance);
    }

    public function test_guest_can_redeem_loyalty_points_over_http(): void
    {
        $account = app(LoyaltyService::class)->accountFor($this->hotel, $this->guest);
        $account->forceFill(['points_balance' => 500, 'lifetime_points' => 500])->save();
        Setting::put('loyalty.enabled', true);
        Setting::put('loyalty.min_redeem_points', 100);
        Setting::put('loyalty.redeem_value', 1.0);

        $this->actingAs($this->guest)
            ->post(route('public.wallet.loyalty.redeem', $this->hotel->slug), [
                'points' => 200,
                'reference' => 'HTTP-REDEEM-1',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(300, (int) $account->fresh()->points_balance);
    }

    public function test_wallet_transfer_and_withdrawal_flow(): void
    {
        Setting::put('wallet.transfers_enabled', true);
        Setting::put('wallet.withdrawals_enabled', true);

        $wallets = app(WalletService::class);
        $wallet = $wallets->walletForUser($this->hotel, $this->guest);
        $wallets->credit($wallet, '1000.00', WalletTransactionCategory::Topup, 'WTX-EXTRAS-FUND');

        $friend = User::factory()->create(['email' => 'friend@example.com']);

        $this->actingAs($this->guest)
            ->post(route('public.wallet.transfer', $this->hotel->slug), [
                'email' => 'friend@example.com',
                'amount' => 250,
                'reference' => 'TRANSFER-TEST-1',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $friendWallet = $wallets->walletForUser($this->hotel, $friend);
        $this->assertEquals('250.00', (string) $friendWallet->fresh()->balance);

        $this->actingAs($this->guest)
            ->post(route('public.wallet.withdrawals.store', $this->hotel->slug), [
                'amount' => 300,
                'bank_name' => 'Test Bank',
                'account_number' => '0123456789',
                'account_name' => $this->guest->name,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $withdrawal = WalletWithdrawal::firstOrFail();
        $this->assertSame(WalletWithdrawalStatus::Pending, $withdrawal->status);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.withdrawals.approve', [$this->hotel->slug, $wallet->id, $withdrawal->id]))
            ->assertRedirect();

        $this->assertSame(WalletWithdrawalStatus::Approved, $withdrawal->fresh()->status);
        $this->assertEquals('450.00', (string) $wallet->fresh()->balance);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.withdrawals.pay', [$this->hotel->slug, $wallet->id, $withdrawal->id]))
            ->assertRedirect();

        $this->assertSame(WalletWithdrawalStatus::Paid, $withdrawal->fresh()->status);
    }

    public function test_large_adjustments_need_a_second_approver(): void
    {
        Setting::put('wallet.adjustment_approval_threshold', 500.0);

        $wallets = app(WalletService::class);
        $manager = User::factory()->create(['name' => 'Manager Two']);
        $manager->teams()->attach($this->hotel, ['role' => TeamRole::Manager->value]);
        $wallet = $wallets->walletForUser($this->hotel, $this->guest);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.adjust', [$this->hotel->slug, $wallet->id]), [
                'direction' => 'credit',
                'amount' => 1000,
                'reason' => 'Goodwill credit',
            ])->assertRedirect();

        // Nothing applied yet — it waits for second-person approval.
        $this->assertEquals('0.00', (string) $wallet->fresh()->balance);
        $adjustment = WalletAdjustment::firstOrFail();
        $this->assertSame(WalletAdjustmentStatus::Pending, $adjustment->status);

        // The requester cannot approve their own adjustment.
        $this->actingAs($this->owner)
            ->post(route('admin.wallets.adjustments.approve', [$this->hotel->slug, $wallet->id, $adjustment->id]))
            ->assertSessionHasErrors('adjustment');

        $this->actingAs($manager)
            ->post(route('admin.wallets.adjustments.approve', [$this->hotel->slug, $wallet->id, $adjustment->id]))
            ->assertRedirect();

        $this->assertSame(WalletAdjustmentStatus::Approved, $adjustment->fresh()->status);
        $this->assertEquals('1000.00', (string) $wallet->fresh()->balance);
    }

    public function test_seasonal_rate_overrides_the_base_price_inside_its_range(): void
    {
        $roomType = RoomType::factory()->create([
            'team_id' => $this->hotel->id,
            'base_price' => 50000,
        ]);
        RoomRateOverride::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
            'starts_on' => '2026-12-20',
            'ends_on' => '2026-12-31',
            'nightly_rate' => 80000,
        ]);

        $quote = app(PriceCalculator::class)->calculate(
            $roomType,
            Carbon::parse('2026-12-24'),
            Carbon::parse('2026-12-26'),
            $this->hotel,
        );

        $this->assertEquals(160000, $quote['subtotal']);
        $this->assertEquals(80000, $quote['nightly_rate']);
    }

    public function test_menu_categories_can_be_reordered_by_drag_drop_endpoint(): void
    {
        $first = MenuCategory::factory()->create(['team_id' => $this->hotel->id, 'sort_order' => 10]);
        $second = MenuCategory::factory()->create(['team_id' => $this->hotel->id, 'sort_order' => 20]);

        $this->actingAs($this->owner)
            ->post(route('admin.menu-categories.reorder', $this->hotel->slug), [
                'ids' => [$second->id, $first->id],
            ])->assertRedirect();

        $this->assertEquals(10, (int) $second->fresh()->sort_order);
        $this->assertEquals(20, (int) $first->fresh()->sort_order);
    }

    public function test_creating_a_hotel_with_starter_data_seeds_sample_content(): void
    {
        $this->actingAs($this->owner)
            ->post(route('teams.store'), [
                'name' => 'Starter Hotel',
                'starter_data' => true,
            ])->assertRedirect();

        $team = Team::query()->where('name', 'Starter Hotel')->firstOrFail();
        hotelContext()->set($team);

        $this->assertDatabaseHas('room_types', ['team_id' => $team->id, 'name' => 'Standard Room']);
        $this->assertDatabaseHas('rooms', ['team_id' => $team->id, 'number' => '101']);
        $this->assertDatabaseHas('menu_items', ['team_id' => $team->id, 'name' => "Chef's Special"]);
        $this->assertDatabaseHas('restaurant_tables', ['team_id' => $team->id, 'name' => 'T1']);
    }
}
