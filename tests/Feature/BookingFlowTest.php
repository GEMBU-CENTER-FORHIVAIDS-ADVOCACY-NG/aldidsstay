<?php

namespace Tests\Feature;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\HotelStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    private function hotel(array $attributes = []): Team
    {
        return Team::factory()->create(array_merge([
            'name' => 'Alpha Inn',
            'slug' => 'alpha-inn',
            'is_public' => true,
            'status' => HotelStatus::Active,
        ], $attributes));
    }

    private function roomType(Team $hotel, array $attributes = []): RoomType
    {
        hotelContext()->set($hotel);

        return RoomType::factory()->create(array_merge([
            'base_price' => 100000,
            'capacity' => 2,
        ], $attributes));
    }

    private function room(Team $hotel, RoomType $type, string $number): Room
    {
        hotelContext()->set($hotel);

        return Room::create([
            'team_id' => $hotel->id,
            'room_type_id' => $type->id,
            'number' => $number,
            'floor' => '1',
            'status' => RoomStatus::Available,
        ]);
    }

    private function booking(
        Team $hotel,
        Room $room,
        string $checkIn,
        string $checkOut,
        BookingStatus $status = BookingStatus::Confirmed,
        ?int $userId = null,
    ): Booking {
        hotelContext()->set($hotel);

        return Booking::create([
            'team_id' => $hotel->id,
            'reference' => 'HTL-'.Str::upper(Str::random(8)),
            'room_id' => $room->id,
            'user_id' => $userId,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'subtotal' => 100000,
            'tax' => 0,
            'service_charge' => 0,
            'total' => 100000,
            'status' => $status,
            'source' => BookingSource::Online,
        ]);
    }

    public function test_booking_page_only_lists_room_types_with_a_free_room(): void
    {
        $hotel = $this->hotel(['tax_percent' => 5, 'service_charge_percent' => 2]);

        $free = $this->roomType($hotel, ['name' => 'Free Suite']);
        $taken = $this->roomType($hotel, ['name' => 'Taken Suite']);

        $freeRoom = $this->room($hotel, $free, '101');
        $takenRoom = $this->room($hotel, $taken, '202');

        $checkIn = now()->addDays(10)->toDateString();
        $checkOut = now()->addDays(12)->toDateString();

        $this->booking($hotel, $takenRoom, $checkIn, $checkOut);

        hotelContext()->clear();

        $this->get("/h/alpha-inn/book?check_in={$checkIn}&check_out={$checkOut}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/create')
                ->where('roomTypes.0.name', 'Free Suite')
                ->missing('roomTypes.1'));

        $this->assertNotSame($freeRoom->room_type_id, $takenRoom->room_type_id);
    }

    public function test_guest_can_create_a_booking_with_server_side_pricing(): void
    {
        Notification::fake();
        Notification::serializeAndRestore();

        $hotel = $this->hotel(['tax_percent' => 5, 'service_charge_percent' => 2]);
        $owner = User::factory()->create();
        $hotel->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $roomType = $this->roomType($hotel, ['name' => 'Garden Suite']);
        $room = $this->room($hotel, $roomType, '101');

        $checkIn = now()->addDays(5)->toDateString();
        $checkOut = now()->addDays(7)->toDateString();

        hotelContext()->clear();

        $response = $this->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'full_name' => 'Ada Guest',
            'email' => 'ada@gmail.com',
            'phone' => '+2348012345678',
        ]);

        $booking = Booking::firstOrFail();

        $response->assertRedirect();
        $this->assertSame($hotel->id, $booking->team_id);
        $this->assertSame($room->id, $booking->room_id);
        $this->assertSame($checkIn, $booking->check_in->toDateString());
        $this->assertSame($checkOut, $booking->check_out->toDateString());
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame(200000.0, (float) $booking->subtotal);
        $this->assertSame(10000.0, (float) $booking->tax);
        $this->assertSame(4000.0, (float) $booking->service_charge);
        $this->assertSame(214000.0, (float) $booking->total);
        $this->assertStringStartsWith('HTL-', $booking->reference);

        $this->assertDatabaseHas('guests', [
            'team_id' => $hotel->id,
            'email' => 'ada@gmail.com',
            'full_name' => 'Ada Guest',
        ]);

        hotelContext()->clear();

        Notification::assertSentOnDemand(BookingConfirmed::class, function (BookingConfirmed $notification): bool {
            $html = $notification->toMail(new AnonymousNotifiable)->render();

            $this->assertStringContainsString('Hello Ada Guest,', $html);
            $this->assertStringContainsString('Room: 101 (Garden Suite)', $html);

            return true;
        });
        Notification::assertSentTo($owner, NewBookingForStaff::class, function (NewBookingForStaff $notification) use ($owner): bool {
            $html = $notification->toMail($owner)->render();

            $this->assertStringContainsString('Guest: Ada Guest', $html);
            $this->assertStringContainsString('Room: 101 (Garden Suite)', $html);

            return true;
        });

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/confirmation')
                ->where('booking.reference', $booking->reference)
                ->where('canManage', false));
    }

    public function test_an_existing_guest_is_reused_for_a_new_booking(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        $guest = Guest::factory()->create([
            'team_id' => $hotel->id,
            'email' => 'repeat@gmail.com',
        ]);

        hotelContext()->clear();

        $this->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'adults' => 1,
            'children' => 0,
            'full_name' => 'Repeat Guest',
            'email' => 'repeat@gmail.com',
            'phone' => '+2348011111111',
        ])->assertRedirect();

        $this->assertSame(1, Guest::count());
        $this->assertSame($guest->id, Booking::firstOrFail()->guest_id);
    }

    public function test_booking_an_overlapping_room_is_rejected(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        $checkIn = now()->addDays(5)->toDateString();
        $checkOut = now()->addDays(7)->toDateString();

        $this->booking($hotel, $room, $checkIn, $checkOut);

        hotelContext()->clear();

        $this->from('/h/alpha-inn/book')
            ->post('/h/alpha-inn/book', [
                'room_id' => $room->id,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'adults' => 2,
                'children' => 0,
                'full_name' => 'Late Guest',
                'email' => 'late@gmail.com',
                'phone' => '+2348022222222',
            ])
            ->assertRedirect('/h/alpha-inn/book')
            ->assertSessionHasErrors('room');

        $this->assertSame(1, Booking::count());
    }

    public function test_guest_booking_without_contact_details_shows_friendly_errors(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        hotelContext()->clear();

        $this->from('/h/alpha-inn/book')
            ->post('/h/alpha-inn/book', [
                'room_id' => $room->id,
                'check_in' => now()->addDays(5)->toDateString(),
                'check_out' => now()->addDays(7)->toDateString(),
                'adults' => 2,
                'children' => 0,
            ])
            ->assertRedirect('/h/alpha-inn/book')
            ->assertSessionHasErrors([
                'full_name' => 'Please enter the guest full name.',
                'email' => 'Please enter the guest email address.',
                'phone' => 'Please enter the guest phone number.',
            ]);

        $this->assertSame(0, Booking::count());
    }

    public function test_booking_with_undeliverable_email_domain_is_rejected(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        hotelContext()->clear();

        // Syntactically shaped but the domain does not exist — Paystack
        // would reject this at payment time, so reject it at booking time.
        $this->from('/h/alpha-inn/book')
            ->post('/h/alpha-inn/book', [
                'room_id' => $room->id,
                'check_in' => now()->addDays(5)->toDateString(),
                'check_out' => now()->addDays(7)->toDateString(),
                'adults' => 2,
                'children' => 0,
                'full_name' => 'Bad Domain',
                'email' => 'mac@donald.yaji',
                'phone' => '+2348099999999',
            ])
            ->assertRedirect('/h/alpha-inn/book')
            ->assertSessionHasErrors([
                'email' => 'Please enter a valid email address.',
            ]);

        $this->assertSame(0, Booking::count());
    }

    public function test_a_room_from_another_hotel_cannot_be_booked(): void
    {
        Notification::fake();

        $hotelA = $this->hotel();
        $hotelB = $this->hotel(['name' => 'Beta Inn', 'slug' => 'beta-inn']);

        $typeB = $this->roomType($hotelB, ['name' => 'Beta Suite']);
        $room = $this->room($hotelB, $typeB, '999');

        hotelContext()->clear();

        $this->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'adults' => 1,
            'children' => 0,
            'full_name' => 'Sneaky Guest',
            'email' => 'sneaky@gmail.com',
            'phone' => '+2348033333333',
        ])->assertSessionHasErrors('room_id');

        $this->assertSame(0, Booking::count());
        $this->assertNotSame($hotelA->id, $hotelB->id);
    }

    public function test_back_to_back_bookings_are_allowed(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        $this->booking(
            $hotel,
            $room,
            now()->addDays(5)->toDateString(),
            now()->addDays(7)->toDateString(),
        );

        hotelContext()->clear();

        $this->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(7)->toDateString(),
            'check_out' => now()->addDays(9)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'full_name' => 'Next Guest',
            'email' => 'next@gmail.com',
            'phone' => '+2348044444444',
        ])->assertRedirect();

        $this->assertSame(2, Booking::count());
    }

    public function test_confirmation_requires_a_valid_signature_or_ownership(): void
    {
        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');
        $booking = $this->booking(
            $hotel,
            $room,
            now()->addDays(5)->toDateString(),
            now()->addDays(7)->toDateString(),
        );

        hotelContext()->clear();

        $url = "/h/alpha-inn/book/{$booking->reference}";
        $this->get($url)->assertForbidden();

        $signed = URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDay(),
            ['hotel' => $hotel->slug, 'booking' => $booking->reference],
        );

        $this->get($signed)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/confirmation')
                ->where('booking.reference', $booking->reference));

        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertForbidden();
    }

    public function test_a_user_can_list_view_and_cancel_their_own_booking(): void
    {
        Notification::fake();

        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');
        $user = User::factory()->create();

        $booking = $this->booking(
            $hotel,
            $room,
            now()->addDays(5)->toDateString(),
            now()->addDays(7)->toDateString(),
            BookingStatus::Confirmed,
            $user->id,
        );

        hotelContext()->clear();

        $this->actingAs($user)
            ->get('/h/alpha-inn/my-bookings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/my-bookings')
                ->where('bookings.data.0.reference', $booking->reference)
                ->where('bookings.total', 1));

        $this->actingAs($user)
            ->get("/h/alpha-inn/my-bookings/{$booking->reference}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/show')
                ->where('booking.reference', $booking->reference));

        $this->actingAs($user)
            ->post("/h/alpha-inn/my-bookings/{$booking->reference}/cancel")
            ->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        Notification::assertSentTo($user, BookingCancelled::class);
    }

    public function test_a_user_cannot_view_another_users_booking(): void
    {
        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');
        $owner = User::factory()->create();

        $booking = $this->booking(
            $hotel,
            $room,
            now()->addDays(5)->toDateString(),
            now()->addDays(7)->toDateString(),
            BookingStatus::Confirmed,
            $owner->id,
        );

        hotelContext()->clear();

        $this->actingAs(User::factory()->create())
            ->get("/h/alpha-inn/my-bookings/{$booking->reference}")
            ->assertForbidden();
    }

    public function test_guest_details_are_required_for_anonymous_bookings(): void
    {
        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel);
        $room = $this->room($hotel, $roomType, '101');

        hotelContext()->clear();

        $this->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'adults' => 1,
            'children' => 0,
        ])->assertSessionHasErrors(['full_name', 'email', 'phone']);

        $this->assertSame(0, Booking::count());
    }

    public function test_too_many_guests_for_a_room_is_rejected(): void
    {
        $hotel = $this->hotel();
        $roomType = $this->roomType($hotel, ['capacity' => 2]);
        $room = $this->room($hotel, $roomType, '101');

        hotelContext()->clear();

        $this->from('/h/alpha-inn/book')->post('/h/alpha-inn/book', [
            'room_id' => $room->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'adults' => 1,
            'children' => 2,
            'full_name' => 'Big Party',
            'email' => 'party@gmail.com',
            'phone' => '+2348055555555',
        ])
            ->assertRedirect('/h/alpha-inn/book')
            ->assertSessionHasErrors([
                'children' => 'This room accommodates up to 2 people. Please reduce the number of adults or children.',
            ]);

        $this->assertSame(0, Booking::count());
    }

    public function test_guest_can_modify_booking_dates_with_repricing(): void
    {
        $hotel = $this->hotel();
        $type = $this->roomType($hotel, ['base_price' => 50000]);
        $room = $this->room($hotel, $type, '303');
        $user = User::factory()->create();

        $booking = $this->booking(
            $hotel,
            $room,
            now()->addDays(10)->toDateString(),
            now()->addDays(12)->toDateString(),
            BookingStatus::Confirmed,
            $user->id,
        );

        $this->actingAs($user)
            ->post(route('public.bookings.modify', [$hotel->slug, $booking->reference]), [
                'check_in' => now()->addDays(10)->toDateString(),
                'check_out' => now()->addDays(14)->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame(now()->addDays(14)->toDateString(), $booking->check_out->toDateString());
        // 4 nights × 50,000 with the hotel's default tax/service (0 in factory).
        $this->assertEquals(200000, (float) $booking->total);
        $this->assertDatabaseHas('booking_charges', [
            'booking_id' => $booking->id,
            'source' => 'room_extension',
        ]);
    }
}
