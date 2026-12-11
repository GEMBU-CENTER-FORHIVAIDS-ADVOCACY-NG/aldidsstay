<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\TeamRole;
use App\Enums\WalletTransactionCategory;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FrontDeskOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Operations Hotel',
            'slug' => 'operations-hotel',
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_manager_rate_override_with_reason_applies_and_receptionist_cannot_override(): void
    {
        $roomType = RoomType::factory()->create(['team_id' => $this->hotel->id, 'base_price' => 50000]);
        $room = Room::factory()->create(['team_id' => $this->hotel->id, 'room_type_id' => $roomType->id]);

        $receptionist = User::factory()->create();
        $receptionist->teams()->attach($this->hotel, ['role' => TeamRole::Receptionist->value]);

        $payload = [
            'room_id' => $room->id,
            'check_in' => today()->addWeek()->toDateString(),
            'check_out' => today()->addWeek()->addDays(2)->toDateString(),
            'adults' => 1,
            'children' => 0,
            'full_name' => 'Walk In',
            'email' => 'walkin@example.com',
            'phone' => '08030000000',
            'status' => BookingStatus::Confirmed->value,
            'source' => 'walk_in',
            'rate_override' => 40000,
            'rate_override_reason' => 'Long-stay discount approved',
        ];

        $this->actingAs($receptionist)
            ->post(route('admin.bookings.store', $this->hotel->slug), $payload)
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.store', $this->hotel->slug), $payload)
            ->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertEquals(40000, (float) $booking->subtotal);
        $this->assertEquals(40000, (float) $booking->total);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'booking.rate_overridden',
        ]);
    }

    public function test_front_desk_shows_todays_operation_metrics(): void
    {
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => BookingStatus::Confirmed,
            'check_in' => now()->toDateString(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('front-desk.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('front-desk/index')
                ->where('metrics.arrivals', 1)
                ->has('arrivals.data', 1)
                ->where('arrivals.total', 1));
    }

    public function test_front_desk_due_checkout_kpi_includes_overdue_guests_first(): void
    {
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDays(3),
            'check_out' => today()->subDay(),
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDay(),
            'check_out' => today(),
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today(),
            'check_out' => today()->addDays(2),
        ]);

        $this->actingAs($this->owner)
            ->get(route('front-desk.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('front-desk/index')
                ->where('metrics.dueCheckouts', 2)
                ->where('metrics.overdueCheckouts', 1)
                ->where('departures.total', 2)
                ->where('departures.data.0.isOverdue', true)
                ->where('departures.data.0.dueLabel', 'Overdue')
                ->where('departures.data.1.dueLabel', 'Due today'));
    }

    public function test_booking_index_defaults_to_calendar_with_todays_arrivals_and_departures(): void
    {
        $today = today()->toDateString();
        $arrival = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $today,
            'check_out' => today()->addDays(2)->toDateString(),
        ]);
        $departure = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDays(2)->toDateString(),
            'check_out' => $today,
        ]);
        $inHouse = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDay()->toDateString(),
            'check_out' => today()->addDays(20)->toDateString(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('admin.bookings.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/bookings/calendar')
                ->where('start', $today)
                ->where('dates.0', $today)
                ->where('rooms', function ($rooms) use ($arrival, $departure, $inHouse, $today) {
                    $bookingIds = collect($rooms)
                        ->flatMap(fn ($room) => collect($room['bookings'])->pluck('id'))
                        ->all();

                    $this->assertEqualsCanonicalizing([$arrival->id, $departure->id, $inHouse->id], $bookingIds);

                    $bookings = collect($rooms)
                        ->flatMap(fn ($room) => collect($room['bookings']))
                        ->keyBy('id');

                    $this->assertSame($today, $bookings[$arrival->id]['calendarDate']);
                    $this->assertSame($today, $bookings[$departure->id]['calendarDate']);
                    $this->assertSame($today, $bookings[$inHouse->id]['calendarDate']);
                    $this->assertSame('Check-in', $bookings[$arrival->id]['calendarEvent']);
                    $this->assertSame('Check-out', $bookings[$departure->id]['calendarEvent']);
                    $this->assertSame('In-house', $bookings[$inHouse->id]['calendarEvent']);

                    return true;
                }));
    }

    public function test_booking_index_defaults_to_todays_arrivals_and_departures(): void
    {
        $today = today()->toDateString();
        $arrival = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $today,
            'check_out' => today()->addDay()->toDateString(),
        ]);
        $departure = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDay()->toDateString(),
            'check_out' => $today,
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDay()->toDateString(),
            'check_out' => today()->addDay()->toDateString(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('admin.bookings.index', [$this->hotel->slug, 'view' => 'list']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/bookings/index')
                ->where('filters.date', $today)
                ->where('bookings.total', 2)
                ->where('bookings.data', function ($bookings) use ($arrival, $departure) {
                    $this->assertEqualsCanonicalizing(
                        [$arrival->id, $departure->id],
                        collect($bookings)->pluck('id')->all(),
                    );

                    return true;
                }));
    }

    public function test_booking_index_filters_arrivals_and_departures_by_selected_date(): void
    {
        $date = today()->addDays(3)->toDateString();
        $arrival = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $date,
            'check_out' => today()->addDays(5)->toDateString(),
        ]);
        $departure = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->addDay()->toDateString(),
            'check_out' => $date,
        ]);
        Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->addDays(4)->toDateString(),
            'check_out' => today()->addDays(6)->toDateString(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('admin.bookings.index', [$this->hotel->slug, 'view' => 'list', 'date' => $date]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date', $date)
                ->where('bookings.total', 2)
                ->where('bookings.data', function ($bookings) use ($arrival, $departure) {
                    $this->assertEqualsCanonicalizing(
                        [$arrival->id, $departure->id],
                        collect($bookings)->pluck('id')->all(),
                    );

                    return true;
                }));
    }

    public function test_front_desk_guest_search_finds_profiles_and_bookings(): void
    {
        $guest = Guest::factory()->create([
            'team_id' => $this->hotel->id,
            'full_name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
        ]);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $guest->id,
            'reference' => 'HTL-SEARCH-1',
        ]);

        $this->actingAs($this->owner)
            ->get(route('front-desk.index', [$this->hotel->slug, 'q' => 'ada@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('search.guests.0.id', $guest->id)
                ->where('search.bookings.0.id', $booking->id));
    }

    public function test_guest_profiles_are_reused_when_email_matches(): void
    {
        $payload = [
            'full_name' => 'Grace Hopper',
            'email' => 'grace@example.com',
            'phone' => '+2348012345678',
        ];

        $this->actingAs($this->owner)
            ->post(route('admin.guests.store', $this->hotel->slug), $payload)
            ->assertRedirect();

        $this->actingAs($this->owner)
            ->post(route('admin.guests.store', $this->hotel->slug), [...$payload, 'full_name' => 'Grace Murray Hopper'])
            ->assertRedirect();

        $this->assertSame(1, Guest::query()->where('email', 'grace@example.com')->count());
        $this->assertDatabaseHas('guests', [
            'team_id' => $this->hotel->id,
            'email' => 'grace@example.com',
            'full_name' => 'Grace Murray Hopper',
        ]);
    }

    public function test_owner_can_toggle_guest_activation(): void
    {
        $guest = Guest::factory()->create(['team_id' => $this->hotel->id]);

        $this->actingAs($this->owner)
            ->post(route('admin.guests.activation', [$this->hotel->slug, $guest->id]))
            ->assertRedirect();

        $this->assertFalse($guest->fresh()->is_active);
    }

    public function test_offline_folio_payment_settles_booking_balance(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
            'status' => BookingStatus::Pending,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Cash->value,
                'amount' => 40000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Cash->value,
            'status' => PaymentStatus::Successful->value,
            'amount' => 40000,
        ]);

        $fresh = $booking->fresh();
        $this->assertSame(40000.0, (float) $fresh->deposit_paid);
        $this->assertSame(BookingStatus::Confirmed, $fresh->status);
        $this->assertSame(60000.0, $fresh->outstandingAmount());
    }

    public function test_folio_payment_can_be_taken_from_guest_wallet_without_pin(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
        ]);
        $wallet = Wallet::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $booking->guest_id,
            'user_id' => null,
            'balance' => 1000,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Wallet->value,
                'amount' => 100,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(900.0, (float) $wallet->fresh()->balance);
        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Wallet->value,
            'status' => PaymentStatus::Successful->value,
            'amount' => 100,
        ]);
    }

    public function test_folio_payments_cannot_exceed_outstanding_balance(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 10000,
            'subtotal' => 10000,
            'deposit_paid' => 9000,
        ]);

        $this->actingAs($this->owner)
            ->from(route('admin.bookings.show', [$this->hotel->slug, $booking->id]))
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Pos->value,
                'amount' => 5000,
            ])
            ->assertRedirect(route('admin.bookings.show', [$this->hotel->slug, $booking->id]))
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::query()->where('payable_id', $booking->id)->count());
    }

    public function test_folio_payments_can_be_recorded_in_multiple_parts_with_different_methods(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
            'status' => BookingStatus::Pending,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Cash->value,
                'amount' => 40000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::BankTransfer->value,
                'amount' => 35000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Other->value,
                'amount' => 25000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        $this->assertSame(100000.0, (float) $fresh->deposit_paid);
        $this->assertSame(0.0, $fresh->outstandingAmount());
        $this->assertSame(3, Payment::query()->where('payable_id', $booking->id)->count());
        $this->assertDatabaseHas('payments', [
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Other->value,
            'amount' => 25000,
            'status' => PaymentStatus::Successful->value,
        ]);
    }

    public function test_refunding_a_folio_payment_to_wallet_restores_balance(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
        ]);
        $wallet = Wallet::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $booking->guest_id,
            'user_id' => null,
            'balance' => 0,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.payments.store', [$this->hotel->slug, $booking->id]), [
                'provider' => PaymentProvider::Cash->value,
                'amount' => 20000,
            ])
            ->assertSessionHasNoErrors();

        $payment = Payment::query()->where('payable_id', $booking->id)->firstOrFail();

        $this->actingAs($this->owner)
            ->post(route('admin.payments.refund', [$this->hotel->slug, $payment->reference]), [
                'amount' => 5000,
                'reason' => 'Guest paid in error.',
                'destination' => RefundDestination::Wallet->value,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(5000.0, (float) $wallet->fresh()->balance);
        $this->assertSame(15000.0, (float) $booking->fresh()->deposit_paid);
    }

    public function test_early_checkout_refunds_unused_room_nights_to_guest_wallet_when_folio_is_paid(): void
    {
        $checkIn = today()->subDays(4);
        $checkOut = today()->addDays(2);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'total' => 80000,
            'deposit_paid' => 125000,
            'status' => BookingStatus::CheckedIn,
        ]);
        $booking->charges()->create([
            'team_id' => $this->hotel->id,
            'description' => 'Room extension: 2 additional nights',
            'amount' => 40000,
            'source' => 'room_extension',
        ]);
        $booking->charges()->create([
            'team_id' => $this->hotel->id,
            'description' => 'Extra services',
            'amount' => 5000,
            'source' => 'manual',
        ]);
        $wallet = Wallet::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $booking->guest_id,
            'user_id' => null,
            'balance' => 1500,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.check-out', [$this->hotel->slug, $booking->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $transaction = WalletTransaction::query()->sole();

        $this->assertSame(41500.0, (float) $wallet->fresh()->balance);
        $this->assertSame(WalletTransactionCategory::Refund, $transaction->category);
        $this->assertSame(40000.0, (float) $transaction->amount);
        $this->assertSame($booking->getMorphClass(), $transaction->source_type);
        $this->assertSame($booking->id, $transaction->source_id);
        $this->assertSame(2, $transaction->meta['unused_nights']);
        $this->assertSame(6, $transaction->meta['scheduled_nights']);
        $this->assertSame(BookingStatus::CheckedOut, $booking->fresh()->status);
        $this->assertSame(85000.0, (float) $booking->fresh()->deposit_paid);
        $this->assertSame(0.0, $booking->fresh()->outstandingAmount());
        $refundCharge = $booking->charges()->where('source', 'early_refund')->sole();
        $this->assertSame(-40000.0, (float) $refundCharge->amount);
    }

    public function test_early_checkout_does_not_refund_when_folio_has_an_outstanding_balance(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDays(3)->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'total' => 100000,
            'deposit_paid' => 80000,
            'status' => BookingStatus::CheckedIn,
        ]);
        $wallet = Wallet::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $booking->guest_id,
            'user_id' => null,
            'balance' => 1500,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.check-out', [$this->hotel->slug, $booking->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1500.0, (float) $wallet->fresh()->balance);
        $this->assertSame(0, WalletTransaction::query()->count());
        $this->assertSame(BookingStatus::CheckedOut, $booking->fresh()->status);
    }

    public function test_early_checkout_refunds_recorded_payments_through_the_wallet_refund_flow(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => today()->subDay()->toDateString(),
            'check_out' => today()->addDay()->toDateString(),
            'total' => 20000,
            'deposit_paid' => 20000,
            'status' => BookingStatus::CheckedIn,
        ]);
        $payment = Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Cash,
            'status' => PaymentStatus::Successful,
            'amount' => 20000,
            'paid_at' => now(),
        ]);
        $wallet = Wallet::factory()->create([
            'team_id' => $this->hotel->id,
            'guest_id' => $booking->guest_id,
            'user_id' => null,
            'balance' => 0,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.check-out', [$this->hotel->slug, $booking->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $refund = $payment->fresh()->refunds()->sole();
        $transaction = WalletTransaction::query()->sole();

        $this->assertSame(RefundDestination::Wallet, $refund->destination);
        $this->assertSame('completed', $refund->status->value);
        $this->assertSame(10000.0, (float) $refund->amount);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->fresh()->status);
        $this->assertSame($refund->getMorphClass(), $transaction->source_type);
        $this->assertSame($refund->id, $transaction->source_id);
        $this->assertSame(10000.0, (float) $wallet->fresh()->balance);
        $this->assertSame(10000.0, (float) $booking->fresh()->deposit_paid);
        $this->assertSame(0.0, $booking->fresh()->outstandingAmount());
    }

    public function test_extending_a_booking_adds_room_charges_to_the_folio(): void
    {
        $checkIn = today()->addDays(3);
        $oldCheckOut = $checkIn->copy()->addDays(2);
        $newCheckOut = $oldCheckOut->copy()->addDays(2);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $oldCheckOut->toDateString(),
            'subtotal' => 100000,
            'total' => 100000,
            'deposit_paid' => 25000,
        ]);
        $booking->room->roomType->update(['base_price' => 50000]);
        $this->hotel->forceFill([
            'tax_percent' => 10,
            'show_tax' => true,
            'service_charge_percent' => 5,
            'show_service_charge' => true,
        ])->save();

        $payload = [
            'room_id' => $booking->room_id,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $newCheckOut->toDateString(),
            'adults' => 1,
            'children' => 0,
        ];

        $this->actingAs($this->owner)
            ->put(route('admin.bookings.update', [$this->hotel->slug, $booking->id]), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $charge = $booking->charges()->sole();

        $this->assertSame('room_extension', $charge->source);
        $this->assertSame(115000.0, (float) $charge->amount);
        $this->assertSame($this->owner->id, $charge->posted_by);
        $this->assertSame(190000.0, $booking->fresh()->outstandingAmount());
        $this->assertSame(100000.0, (float) $booking->fresh()->total);

        $this->actingAs($this->owner)
            ->get(route('admin.bookings.folio', [$this->hotel->slug, $booking->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('booking.charges.0.description', $charge->description)
                ->where('booking.charges.0.source', 'Room extension')
                ->where('booking.outstanding', 190000));

        $this->actingAs($this->owner)
            ->put(route('admin.bookings.update', [$this->hotel->slug, $booking->id]), $payload)
            ->assertRedirect();

        $this->assertSame(1, $booking->charges()->count());
    }

    public function test_printable_folio_includes_charges_and_payments(): void
    {
        $checkIn = today()->addDays(2);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkIn->copy()->addDays(3)->toDateString(),
            'total' => 80000,
            'subtotal' => 80000,
            'deposit_paid' => 20000,
            'status' => BookingStatus::Confirmed,
        ]);
        Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'provider' => PaymentProvider::Cash,
            'status' => PaymentStatus::Successful,
            'amount' => 20000,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('admin.bookings.folio', [$this->hotel->slug, $booking->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/bookings/folio')
                ->where('booking.reference', $booking->reference)
                ->where('booking.nights', 3)
                ->has('booking.payments', 1)
                ->where('hotel.name', $this->hotel->name));
    }

    public function test_public_review_is_moderated_before_admin_approval(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'reference' => 'BK-MOD1',
            'status' => BookingStatus::CheckedOut,
        ]);
        $booking->guest->update(['email' => 'happy@example.com']);

        $this->post(route('public.review.store', $this->hotel->slug), [
            'name' => 'Happy Guest',
            'email' => 'happy@example.com',
            'rating' => 5,
            'comment' => 'A wonderful stay with excellent service.',
            'booking_reference' => 'BK-MOD1',
        ])->assertRedirect();

        $review = Review::query()->where('author_name', 'Happy Guest')->firstOrFail();
        $this->assertFalse($review->is_approved);

        $this->actingAs($this->owner)
            ->put(route('admin.reviews.update', [$this->hotel->slug, $review->id]), ['is_approved' => true])
            ->assertRedirect();

        $this->assertTrue($review->fresh()->is_approved);
        $this->get(route('public.review', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reviews.0.author', 'Happy Guest'));
    }

    public function test_contact_messages_are_visible_in_the_admin_inbox(): void
    {
        $message = ContactMessage::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Inbox Sender',
            'email' => 'sender@example.com',
            'subject' => 'Question',
            'message' => 'Do you have a quiet room available?',
        ]);

        $this->actingAs($this->owner)
            ->get(route('admin.contact-messages.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/contact-messages/index')
                ->where('messages.data.0.id', $message->id));

        $this->actingAs($this->owner)
            ->put(route('admin.contact-messages.update', [$this->hotel->slug, $message->id]), ['is_read' => true])
            ->assertRedirect();

        $this->assertTrue($message->fresh()->is_read);
    }
}
