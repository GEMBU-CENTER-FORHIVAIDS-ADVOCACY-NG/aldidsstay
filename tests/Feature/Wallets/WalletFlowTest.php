<?php

namespace Tests\Feature\Wallets;

use App\Enums\BookingStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\TeamRole;
use App\Enums\WalletStatus;
use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientBalance;
use App\Exceptions\LimitExceeded;
use App\Exceptions\WalletException;
use App\Exceptions\WalletFrozen;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\PaymentWebhookEvent;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Notifications\WalletFrozen as WalletFrozenNotification;
use App\Notifications\WalletToppedUp;
use App\Services\Payments\PaymentSettings;
use App\Services\Wallets\WalletService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Throwable;

class WalletFlowTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_walletsecret1234';

    private Team $hotel;

    private User $owner;

    private PaymentGateway $gateway;

    private WalletService $wallets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Wallet Flow Hotel',
            'slug' => 'wallet-flow-hotel',
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);

        $this->gateway = PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_wallet1234',
            'secret_key' => 'sk_test_wallet123456',
            'webhook_secret' => self::WEBHOOK_SECRET,
        ]);
        app(PaymentSettings::class)->clearCache($this->hotel);

        $this->wallets = app(WalletService::class);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_credits_and_debits_are_idempotent_by_reference(): void
    {
        $wallet = $this->userWallet();

        $credit = $this->wallets->credit(
            wallet: $wallet,
            amount: '250.00',
            category: WalletTransactionCategory::Topup,
            reference: 'WTX-IDEM-CREDIT',
            description: 'Initial wallet credit',
        );

        $this->assertSame(WalletTransactionType::Credit, $credit->type);
        $this->assertEquals('250.00', $credit->balance_after);
        $this->assertEquals('0.00', $credit->balance_before);

        $repeatCredit = $this->wallets->credit(
            wallet: $wallet,
            amount: '999.00',
            category: WalletTransactionCategory::Topup,
            reference: 'WTX-IDEM-CREDIT',
        );

        $this->assertSame($credit->id, $repeatCredit->id);
        $this->assertEquals('250.00', $wallet->fresh()->balance);
        $this->assertSame(1, $this->transactions($wallet)->count());

        $debit = $this->wallets->debit(
            wallet: $wallet,
            amount: '100.00',
            category: WalletTransactionCategory::Payment,
            reference: 'WTX-IDEM-DEBIT',
        );

        $this->assertSame(WalletTransactionType::Debit, $debit->type);
        $this->assertEquals('250.00', $debit->balance_before);
        $this->assertEquals('150.00', $debit->balance_after);

        $repeatDebit = $this->wallets->debit(
            wallet: $wallet,
            amount: '999.00',
            category: WalletTransactionCategory::Payment,
            reference: 'WTX-IDEM-DEBIT',
        );

        $this->assertSame($debit->id, $repeatDebit->id);
        $this->assertEquals('150.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
    }

    public function test_a_reference_cannot_be_reused_for_a_different_wallet(): void
    {
        $first = $this->userWallet();
        $second = $this->userWallet(User::factory()->create());

        $this->wallets->credit($first, '50.00', WalletTransactionCategory::Topup, 'WTX-SHARED-REF');

        $this->assertWalletThrows(
            WalletException::class,
            fn () => $this->wallets->credit($second, '25.00', WalletTransactionCategory::Topup, 'WTX-SHARED-REF'),
            'belongs to another wallet',
        );

        $this->assertEquals('0.00', $second->fresh()->balance);
        $this->assertSame(0, $this->transactions($second)->count());
    }

    public function test_debit_rejects_insufficient_balance_without_touching_the_ledger(): void
    {
        $wallet = $this->userWallet();
        $this->wallets->credit($wallet, '50.00', WalletTransactionCategory::Topup, 'WTX-LOW-BALANCE');

        $this->assertWalletThrows(
            InsufficientBalance::class,
            fn () => $this->wallets->debit($wallet, '50.01', WalletTransactionCategory::Payment, 'WTX-TOO-BIG'),
            'Insufficient wallet balance',
        );

        $this->assertEquals('50.00', $wallet->fresh()->balance);
        $this->assertSame(1, $this->transactions($wallet)->count());
        $this->assertDatabaseMissing('wallet_transactions', ['reference' => 'WTX-TOO-BIG']);
    }

    public function test_frozen_wallet_blocks_debits_but_still_accepts_credits(): void
    {
        $wallet = $this->userWallet();
        $this->wallets->credit($wallet, '500.00', WalletTransactionCategory::Topup, 'WTX-FROZEN-FUND');
        $this->wallets->freeze($wallet, 'Suspected fraud', $this->owner);

        $this->assertSame(WalletStatus::Frozen, $wallet->fresh()->status);

        $this->assertWalletThrows(
            WalletFrozen::class,
            fn () => $this->wallets->debit($wallet->fresh(), '100.00', WalletTransactionCategory::Payment, 'WTX-FROZEN-DEBIT'),
            'Suspected fraud',
        );

        $this->assertEquals('500.00', $wallet->fresh()->balance);
        $this->assertSame(1, $this->transactions($wallet)->count());

        $this->wallets->credit($wallet->fresh(), '100.00', WalletTransactionCategory::Topup, 'WTX-FROZEN-CREDIT');

        $this->assertEquals('600.00', $wallet->fresh()->balance);
        Notification::assertSentTo($this->owner, WalletFrozenNotification::class);
    }

    public function test_per_transaction_and_daily_spend_limits_are_enforced(): void
    {
        $this->setting('wallet.per_transaction_limit', 1000.00);
        $this->setting('wallet.daily_spend_limit', 1500.00);

        $wallet = $this->userWallet();
        $this->wallets->credit($wallet, '3000.00', WalletTransactionCategory::Topup, 'WTX-LIMIT-FUND');

        $this->assertWalletThrows(
            LimitExceeded::class,
            fn () => $this->wallets->debit($wallet, '1000.01', WalletTransactionCategory::Payment, 'WTX-PER-TX'),
            'per-transaction spend limit',
        );

        $this->wallets->debit($wallet, '1000.00', WalletTransactionCategory::Payment, 'WTX-LIMIT-OK');

        $this->assertWalletThrows(
            LimitExceeded::class,
            fn () => $this->wallets->debit($wallet, '500.01', WalletTransactionCategory::Payment, 'WTX-DAILY'),
            'daily spend limit',
        );

        $this->assertEquals('2000.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
        $this->assertDatabaseMissing('wallet_transactions', ['reference' => 'WTX-PER-TX']);
        $this->assertDatabaseMissing('wallet_transactions', ['reference' => 'WTX-DAILY']);
    }

    public function test_wallets_and_balances_are_isolated_between_hotels(): void
    {
        $otherHotel = Team::factory()->create([
            'name' => 'Other Wallet Hotel',
            'slug' => 'other-wallet-hotel',
        ]);
        $otherUser = User::factory()->create();
        $otherUser->teams()->attach($otherHotel, ['role' => TeamRole::Owner->value]);

        $first = $this->userWallet();
        $this->wallets->credit($first, '250.00', WalletTransactionCategory::Topup, 'WTX-ISOLATED-HOTEL');

        hotelContext()->set($otherHotel);
        $second = $this->wallets->walletForUser($otherHotel, $otherUser);

        $this->assertSame(0, Money::minor((string) $second->balance));
        $this->assertSame(0, $this->transactions($second)->count());
        $this->assertNull($this->wallets->findForOwner($otherHotel, $this->owner));
        $this->assertTrue($this->wallets->findForOwner($this->hotel, $this->owner)->is($first));

        hotelContext()->set($this->hotel);
        $this->actingAs($this->owner)
            ->get(route('admin.wallets.show', [$this->hotel->slug, $second->id]))
            ->assertNotFound();
    }

    public function test_guest_wallet_is_merged_into_a_verified_users_wallet_without_duplicating_funds(): void
    {
        $guest = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'email' => $this->owner->email,
            'user_id' => null,
        ]);
        $guestWallet = $this->wallet([
            'guest_id' => $guest->id,
            'user_id' => null,
            'balance' => '0.00',
        ]);
        $this->wallets->credit($guestWallet, '250.00', WalletTransactionCategory::Topup, 'WTX-MERGE-FUND');

        $wallet = $this->wallets->walletForUser($this->hotel, $this->owner);

        $this->assertSame(25000, Money::minor((string) $wallet->balance));
        $this->assertSame($wallet->id, $this->wallets->findForOwner($this->hotel, $this->owner)->id);
        $this->assertSame(WalletStatus::Closed, $guestWallet->fresh()->status);
        $this->assertSame($this->owner->id, $guest->fresh()->user_id);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $guestWallet->id,
            'reference' => 'WALLET-MERGE-'.$guestWallet->id.'-DEBIT',
            'type' => WalletTransactionType::Debit->value,
            'category' => WalletTransactionCategory::Transfer->value,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'WALLET-MERGE-'.$guestWallet->id.'-CREDIT',
            'type' => WalletTransactionType::Credit->value,
            'category' => WalletTransactionCategory::Transfer->value,
        ]);

        // Closed guest wallets are skipped, so repeated merges are idempotent.
        $this->assertSame(0, $this->wallets->mergeGuestWalletsForUser($this->hotel, $this->owner, $wallet));
        $this->assertEquals('250.00', $wallet->fresh()->balance);
        $this->assertSame(
            3,
            WalletTransaction::withoutHotelScope()->where('team_id', $this->hotel->id)->count(),
        );
    }

    public function test_front_desk_can_fund_a_wallet_with_a_configured_bonus(): void
    {
        $this->setting('wallet.bonus_rules', [
            ['min' => 10000.00, 'bonus' => 2000.00],
        ]);
        $wallet = $this->wallet(['balance' => '1000.00']);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.topup', [$this->hotel->slug, $wallet->id]), [
                'amount' => '10000.00',
                'method' => 'cash',
                'reason' => 'Guest paid at reception.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals('13000.00', $wallet->fresh()->balance);

        $topup = WalletTopup::where('wallet_id', $wallet->id)->firstOrFail();

        $this->assertSame(WalletTopupStatus::Successful, $topup->status);
        $this->assertEquals('10000.00', $topup->amount);
        $this->assertEquals('2000.00', $topup->bonus_amount);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'FD-TOPUP-'.$topup->id,
            'category' => WalletTransactionCategory::Topup->value,
            'amount' => '10000.00',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'FD-TOPUP-'.$topup->id.'-BONUS',
            'category' => WalletTransactionCategory::Bonus->value,
            'amount' => '2000.00',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'wallet.front_desk_topup',
        ]);
    }

    public function test_staff_without_wallet_permission_cannot_fund_or_manage_wallets(): void
    {
        $kitchen = User::factory()->create();
        $kitchen->teams()->attach($this->hotel, ['role' => TeamRole::Kitchen->value]);
        $wallet = $this->wallet(['balance' => '1000.00']);

        $this->actingAs($kitchen)
            ->post(route('admin.wallets.topup', [$this->hotel->slug, $wallet->id]), [
                'amount' => '500.00',
                'method' => 'cash',
            ])
            ->assertForbidden();

        $this->actingAs($kitchen)
            ->post(route('admin.wallets.adjust', [$this->hotel->slug, $wallet->id]), [
                'direction' => 'credit',
                'amount' => '500.00',
                'reason' => 'Not authorised.',
            ])
            ->assertForbidden();

        $this->actingAs($kitchen)
            ->post(route('admin.wallets.freeze', [$this->hotel->slug, $wallet->id]), [
                'reason' => 'Not authorised.',
            ])
            ->assertForbidden();

        $this->actingAs($kitchen)
            ->post(route('admin.wallets.unfreeze', [$this->hotel->slug, $wallet->id]))
            ->assertForbidden();

        $this->assertEquals('1000.00', $wallet->fresh()->balance);
        $this->assertSame(WalletStatus::Active, $wallet->fresh()->status);
        $this->assertSame(0, $this->transactions($wallet)->count());
        $this->assertSame(0, AuditLog::withoutHotelScope()->where('team_id', $this->hotel->id)->count());
    }

    public function test_owner_can_adjust_freeze_and_unfreeze_a_wallet(): void
    {
        $wallet = $this->wallet(['balance' => '5000.00']);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.adjust', [$this->hotel->slug, $wallet->id]), [
                'direction' => 'credit',
                'amount' => '250.00',
                'reason' => 'Goodwill gesture.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals('5250.00', $wallet->fresh()->balance);
        $this->assertDatabaseHas('wallet_adjustments', [
            'team_id' => $this->hotel->id,
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => '250.00',
            'status' => 'approved',
            'requested_by' => $this->owner->id,
            'approved_by' => $this->owner->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'wallet.adjustment.approved',
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.freeze', [$this->hotel->slug, $wallet->id]), [
                'reason' => 'Under review.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(WalletStatus::Frozen, $wallet->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'wallet.frozen',
        ]);

        $this->assertWalletThrows(
            WalletFrozen::class,
            fn () => $this->wallets->debit($wallet->fresh(), '100.00', WalletTransactionCategory::Payment, 'WTX-FROZEN-ADMIN'),
        );

        $this->actingAs($this->owner)
            ->post(route('admin.wallets.unfreeze', [$this->hotel->slug, $wallet->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(WalletStatus::Active, $wallet->fresh()->status);
        $this->assertSame(0, $wallet->fresh()->pin_attempts);
        $this->assertNull($wallet->fresh()->locked_until);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'wallet.unfrozen',
        ]);
    }

    public function test_wallets_reconcile_reports_and_fixes_balance_drift(): void
    {
        $wallet = $this->wallet();
        $this->wallets->credit($wallet, '1000.00', WalletTransactionCategory::Topup, 'WTX-RECONCILE-FUND');

        $wallet->forceFill(['balance' => '900.00'])->save();

        $this->artisan('wallets:reconcile')
            ->expectsOutputToContain('Wallet #'.$wallet->id)
            ->assertExitCode(0);

        $this->assertEquals('900.00', $wallet->fresh()->balance);

        $this->artisan('wallets:reconcile', ['--fix' => true])
            ->expectsOutputToContain('corrected')
            ->assertExitCode(0);

        $this->assertEquals('1000.00', $wallet->fresh()->balance);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'wallet.reconciled',
        ]);

        $this->artisan('wallets:reconcile')
            ->expectsOutputToContain('All wallet balances match their ledger.')
            ->assertExitCode(0);
    }

    public function test_signed_wallet_payment_settles_a_booking_once(): void
    {
        $booking = $this->booking(['user_id' => $this->owner->id]);
        $wallet = $this->userWallet();
        $this->wallets->credit($wallet, '400.00', WalletTransactionCategory::Topup, 'WTX-BOOKING-FUND');

        $url = URL::temporarySignedRoute(
            'public.payments.booking.wallet',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $booking->reference],
        );
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post($url, ['amount' => '300.00'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $paymentReference = 'WALLET-BOOKING-'.$booking->id.'-30000';
        $payment = Payment::withoutHotelScope()->where('reference', $paymentReference)->firstOrFail();

        $this->assertSame(PaymentProvider::Wallet, $payment->provider);
        $this->assertSame(PaymentStatus::Successful, $payment->status);
        $this->assertEquals('300.00', $payment->amount);
        $this->assertEquals('300.00', $booking->fresh()->deposit_paid);
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertEquals('100.00', $wallet->fresh()->balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'WTX-'.$paymentReference,
            'type' => WalletTransactionType::Debit->value,
            'category' => WalletTransactionCategory::Payment->value,
            'source_type' => $booking->getMorphClass(),
            'source_id' => $booking->id,
        ]);

        $this->actingAs($outsider)
            ->post($url, ['amount' => '300.00'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::withoutHotelScope()->where('reference', $paymentReference)->count());
        $this->assertSame(2, $this->transactions($wallet)->count());
        $this->assertEquals('100.00', $wallet->fresh()->balance);
        $this->assertEquals('300.00', $booking->fresh()->deposit_paid);
    }

    public function test_unsigned_wallet_payment_is_forbidden_and_overpayment_is_rejected(): void
    {
        $booking = $this->booking(['user_id' => $this->owner->id]);
        $wallet = $this->userWallet();
        $this->wallets->credit($wallet, '400.00', WalletTransactionCategory::Topup, 'WTX-UNSIGNED-FUND');
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post(route('public.payments.booking.wallet', [$this->hotel->slug, $booking->reference]), [
                'amount' => '100.00',
            ])
            ->assertForbidden();

        $url = URL::temporarySignedRoute(
            'public.payments.booking.wallet',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $booking->reference],
        );

        $this->actingAs($this->owner)
            ->post($url, ['amount' => '5000.00'])
            ->assertRedirect()
            ->assertSessionHasErrors('wallet');

        $this->assertEquals('400.00', $wallet->fresh()->balance);
        $this->assertSame(1, $this->transactions($wallet)->count());
        $this->assertSame(0, Payment::withoutHotelScope()->where('payable_id', $booking->id)->count());
    }

    public function test_wallet_pin_can_be_set(): void
    {
        $wallet = $this->userWallet();

        $this->actingAs($this->owner)
            ->patch(route('public.wallet.pin', $this->hotel->slug), ['pin' => '1234'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $wallet->refresh();

        $this->assertTrue(Hash::check('1234', $wallet->pin_hash));
        $this->assertSame(0, $wallet->pin_attempts);
        $this->assertNull($wallet->locked_until);
    }

    public function test_paystack_webhook_credits_an_online_topup_with_bonus_once(): void
    {
        $this->setting('wallet.bonus_rules', [
            ['min' => 500.00, 'bonus' => 50.00],
        ]);

        [$wallet, $topup, $payment] = $this->pendingTopupPayment('PSK-WALLET-WEBHOOK', '500.00');
        $payload = $this->webhookPayload('PSK-WALLET-WEBHOOK', 50000);

        $this->postWalletWebhook($payload)->assertOk();

        $this->assertSame(PaymentStatus::Successful, $payment->fresh()->status);
        $this->assertSame(WalletTopupStatus::Successful, $topup->fresh()->status);
        $this->assertEquals('50.00', $topup->fresh()->bonus_amount);
        $this->assertEquals('550.00', $wallet->fresh()->balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'TOPUP-'.$topup->id.'-PAYMENT',
            'category' => WalletTransactionCategory::Topup->value,
            'amount' => '500.00',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'reference' => 'TOPUP-'.$topup->id.'-BONUS',
            'category' => WalletTransactionCategory::Bonus->value,
            'amount' => '50.00',
        ]);
        $this->assertSame(1, PaymentWebhookEvent::withoutHotelScope()->count());
        Notification::assertSentTo($this->owner, WalletToppedUp::class, 2);

        $this->postWalletWebhook($payload)->assertOk();

        $this->assertEquals('550.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
        $this->assertSame(1, PaymentWebhookEvent::withoutHotelScope()->count());

        $this->postWalletWebhook($payload, 'wallet-webhook-redelivery')->assertOk();

        $this->assertEquals('550.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
        $this->assertSame(2, PaymentWebhookEvent::withoutHotelScope()->count());
        Notification::assertSentTo($this->owner, WalletToppedUp::class, 2);
    }

    public function test_signed_callback_credits_an_online_wallet_topup_once(): void
    {
        $this->setting('wallet.bonus_rules', [
            ['min' => 200.00, 'bonus' => 20.00],
        ]);

        [$wallet, $topup, $payment] = $this->pendingTopupPayment('PSK-WALLET-CALLBACK', '200.00');

        Http::fake([
            'api.paystack.co/transaction/verify/PSK-WALLET-CALLBACK' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'PSK-WALLET-CALLBACK',
                    'amount' => 20000,
                    'currency' => 'NGN',
                ],
            ]),
        ]);

        $url = URL::temporarySignedRoute(
            'public.payments.callback',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'payment' => $payment->reference],
        );

        $this->get($url)
            ->assertRedirect(route('public.wallet.index', $this->hotel->slug));

        $this->assertSame(PaymentStatus::Successful, $payment->fresh()->status);
        $this->assertSame(WalletTopupStatus::Successful, $topup->fresh()->status);
        $this->assertEquals('20.00', $topup->fresh()->bonus_amount);
        $this->assertEquals('220.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'transaction/verify/PSK-WALLET-CALLBACK'));

        $this->get($url)
            ->assertRedirect(route('public.wallet.index', $this->hotel->slug));

        $this->assertEquals('220.00', $wallet->fresh()->balance);
        $this->assertSame(2, $this->transactions($wallet)->count());
        Notification::assertSentTo($this->owner, WalletToppedUp::class, 2);
    }

    private function setting(string $key, mixed $value, ?Team $hotel = null): void
    {
        Setting::withoutHotelScope()->updateOrCreate(
            [
                'team_id' => ($hotel ?? $this->hotel)->id,
                'key' => $key,
            ],
            ['value' => $value],
        );
    }

    private function userWallet(?User $user = null, ?Team $hotel = null): Wallet
    {
        $hotel ??= $this->hotel;
        hotelContext()->set($hotel);

        return $this->wallets->walletForUser($hotel, $user ?? $this->owner);
    }

    /** @param array<string, mixed> $attributes */
    private function wallet(array $attributes = [], ?Team $hotel = null): Wallet
    {
        $hotel ??= $this->hotel;
        hotelContext()->set($hotel);

        return Wallet::factory()->create(array_merge(['team_id' => $hotel->id], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function booking(array $attributes = []): Booking
    {
        hotelContext()->set($this->hotel);

        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        $room = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $roomType->id,
        ]);
        $guest = Guest::factory()->create(['team_id' => $this->hotel->id]);

        return Booking::factory()->create(array_merge([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'guest_id' => $guest->id,
            'user_id' => null,
            'total' => '1000.00',
            'subtotal' => '1000.00',
            'deposit_paid' => '0.00',
            'status' => BookingStatus::Pending,
        ], $attributes));
    }

    /** @return array{Wallet, WalletTopup, Payment} */
    private function pendingTopupPayment(string $gatewayReference, string $amount): array
    {
        $wallet = $this->userWallet();

        $topup = WalletTopup::create([
            'team_id' => $this->hotel->id,
            'wallet_id' => $wallet->id,
            'amount' => Money::format(Money::minor($amount)),
            'bonus_amount' => '0.00',
            'status' => WalletTopupStatus::Pending,
        ]);

        $payment = Payment::withoutHotelScope()->create([
            'team_id' => $this->hotel->id,
            'reference' => 'PAY-WALLET-'.Str::upper(Str::random(6)),
            'payable_type' => $topup->getMorphClass(),
            'payable_id' => $topup->id,
            'payment_gateway_id' => $this->gateway->id,
            'provider' => PaymentProvider::Paystack,
            'gateway_reference' => $gatewayReference,
            'amount' => Money::format(Money::minor($amount)),
            'fee' => 0,
            'currency' => 'NGN',
            'status' => PaymentStatus::Pending,
            'channel' => 'online',
            'paid_at' => null,
        ]);

        return [$wallet, $topup, $payment];
    }

    /** @return array<string, mixed> */
    private function webhookPayload(string $reference, int $amountMinor): array
    {
        return [
            'event' => 'charge.success',
            'data' => [
                'reference' => $reference,
                'status' => 'success',
                'amount' => $amountMinor,
                'currency' => 'NGN',
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function postWalletWebhook(array $payload, ?string $eventId = null): TestResponse
    {
        $content = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $content, self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            route('webhooks.paystack', $this->hotel->slug),
            [],
            [],
            [],
            [
                'HTTP_X-PAYSTACK-SIGNATURE' => $signature,
                'HTTP_X-PAYSTACK-EVENT-ID' => $eventId ?? hash('sha256', $content),
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $content,
        );
    }

    private function transactions(Wallet $wallet): Builder
    {
        return WalletTransaction::withoutHotelScope()->where('wallet_id', $wallet->id);
    }

    private function assertWalletThrows(string $exception, callable $callback, ?string $message = null): void
    {
        try {
            $callback();
        } catch (Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);

            if ($message !== null) {
                $this->assertStringContainsString($message, $thrown->getMessage());
            }

            return;
        }

        $this->fail("Expected {$exception} was not thrown.");
    }
}
