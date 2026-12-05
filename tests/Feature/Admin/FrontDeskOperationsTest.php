<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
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
                ->has('arrivals', 1));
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

    public function test_printable_folio_includes_charges_and_payments(): void
    {
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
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
