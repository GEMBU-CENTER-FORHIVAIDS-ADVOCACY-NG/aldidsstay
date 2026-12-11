<?php

namespace Tests\Unit;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Offer;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Services\AvailabilityService;
use App\Services\PriceCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_price_calculator_applies_nights_discount_tax_and_service_charge(): void
    {
        $hotel = Team::factory()->create([
            'tax_percent' => 7.5,
            'service_charge_percent' => 5,
            'show_tax' => true,
            'show_service_charge' => true,
        ]);
        hotelContext()->set($hotel);

        $roomType = RoomType::factory()->create(['base_price' => 10000]);
        $offer = Offer::create([
            'team_id' => $hotel->id,
            'title' => 'Festive Sale',
            'slug' => 'festive-sale',
            'code' => 'FESTIVE10',
            'discount_percent' => 10,
            'discount_type' => 'percentage',
            'is_active' => true,
        ]);

        $quote = app(PriceCalculator::class)->calculate(
            $roomType,
            Carbon::parse('2026-12-20'),
            Carbon::parse('2026-12-23'),
            $hotel,
            $offer,
        );

        $this->assertEquals(3, $quote['nights']);
        $this->assertEquals(30000, $quote['subtotal']);
        $this->assertEquals(3000, $quote['discount']);
        $this->assertEquals(2025, $quote['tax']);
        $this->assertEquals(1350, $quote['service_charge']);
        $this->assertEquals(30375, $quote['total']);
        $this->assertEquals(9112.5, $quote['deposit']);
    }

    public function test_availability_blocks_overlapping_bookings_but_not_back_to_back_stays(): void
    {
        $hotel = Team::factory()->create();
        hotelContext()->set($hotel);

        $roomType = RoomType::factory()->create();
        $room = Room::factory()->create(['room_type_id' => $roomType->id]);

        Booking::factory()->create([
            'room_id' => $room->id,
            'status' => BookingStatus::Confirmed,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-23',
        ]);

        $availability = app(AvailabilityService::class);

        $this->assertFalse($availability->isRoomAvailable(
            $room,
            Carbon::parse('2026-12-22'),
            Carbon::parse('2026-12-24'),
        ));
        $this->assertTrue($availability->isRoomAvailable(
            $room,
            Carbon::parse('2026-12-23'),
            Carbon::parse('2026-12-25'),
        ));
        $this->assertTrue($availability->isRoomAvailable(
            $room,
            Carbon::parse('2026-12-19'),
            Carbon::parse('2026-12-20'),
        ));

        Booking::query()->update(['status' => BookingStatus::Cancelled->value]);

        $this->assertTrue($availability->isRoomAvailable(
            $room->fresh(),
            Carbon::parse('2026-12-22'),
            Carbon::parse('2026-12-24'),
        ));
    }
}
