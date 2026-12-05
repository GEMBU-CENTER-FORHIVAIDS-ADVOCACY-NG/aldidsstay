<?php

namespace Tests\Feature;

use App\Enums\HotelStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\Offer;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingPromoTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();
        parent::tearDown();
    }

    public function test_guest_booking_applies_valid_promo_code(): void
    {
        Notification::fake();

        $hotel = Team::factory()->create([
            'name' => 'Promo Inn',
            'slug' => 'promo-inn',
            'is_public' => true,
            'status' => HotelStatus::Active,
            'tax_percent' => 10,
            'service_charge_percent' => 0,
        ]);
        hotelContext()->set($hotel);

        $type = RoomType::factory()->create(['base_price' => 10000, 'capacity' => 2]);
        $room = Room::create([
            'team_id' => $hotel->id,
            'room_type_id' => $type->id,
            'number' => '101',
            'floor' => '1',
            'status' => RoomStatus::Available,
        ]);
        $offer = Offer::create([
            'team_id' => $hotel->id,
            'title' => 'Save 10',
            'slug' => 'save-10',
            'code' => 'SAVE10',
            'discount_type' => 'percent',
            'discount_percent' => 10,
            'is_active' => true,
        ]);

        hotelContext()->clear();

        $checkIn = now()->addDays(10)->toDateString();
        $checkOut = now()->addDays(12)->toDateString();

        $response = $this->post('/h/promo-inn/book', [
            'room_id' => $room->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'full_name' => 'Promo Guest',
            'email' => 'promo@example.com',
            'phone' => '08000000000',
            'promo_code' => 'save10',
        ]);

        $response->assertRedirect();

        $booking = Booking::withoutHotelScope()->first();
        $this->assertNotNull($booking);
        $this->assertSame($offer->id, $booking->offer_id);
        $this->assertSame('SAVE10', $booking->promo_code);
        $this->assertSame('20000.00', (string) $booking->subtotal);
        $this->assertSame('2000.00', (string) $booking->discount);
        $this->assertSame('1800.00', (string) $booking->tax);
        $this->assertSame('19800.00', (string) $booking->total);

        $this->assertDatabaseHas('offers', ['id' => $offer->id, 'used_count' => 1]);
    }

    public function test_invalid_promo_code_is_rejected(): void
    {
        $hotel = Team::factory()->create([
            'slug' => 'promo-bad',
            'is_public' => true,
            'status' => HotelStatus::Active,
        ]);
        hotelContext()->set($hotel);
        $type = RoomType::factory()->create(['base_price' => 10000, 'capacity' => 2]);
        $room = Room::create([
            'team_id' => $hotel->id, 'room_type_id' => $type->id, 'number' => '101', 'floor' => '1', 'status' => RoomStatus::Available,
        ]);
        hotelContext()->clear();

        $checkIn = now()->addDays(10)->toDateString();
        $checkOut = now()->addDays(12)->toDateString();

        $this->post('/h/promo-bad/book', [
            'room_id' => $room->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'full_name' => 'Promo Guest',
            'email' => 'promo@example.com',
            'phone' => '08000000000',
            'promo_code' => 'NOPE',
        ])->assertSessionHasErrors('promo_code');

        $this->assertDatabaseCount('bookings', 0);
    }
}
