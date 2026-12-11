<?php

namespace Tests\Feature\Jobs;

use App\Enums\BookingStatus;
use App\Enums\HotelStatus;
use App\Jobs\ExpirePendingBookings;
use App\Jobs\SendBookingReminders;
use App\Models\Booking;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ScheduledJobsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_expire_pending_bookings_runs_per_hotel_and_clears_context(): void
    {
        $hotelA = Team::factory()->create(['status' => HotelStatus::Active]);
        $hotelB = Team::factory()->create(['status' => HotelStatus::Active]);

        hotelContext()->set($hotelA);
        $stale = Booking::factory()->create([
            'team_id' => $hotelA->id,
            'status' => BookingStatus::Pending,
            'created_at' => now()->subDays(2),
            'check_in' => today()->addDays(7),
            'check_out' => today()->addDays(9),
        ]);

        hotelContext()->set($hotelB);
        $fresh = Booking::factory()->create([
            'team_id' => $hotelB->id,
            'status' => BookingStatus::Pending,
            'created_at' => now(),
            'check_in' => today()->addDays(7),
            'check_out' => today()->addDays(9),
        ]);

        hotelContext()->clear();
        (new ExpirePendingBookings)->handle();

        $this->assertSame(BookingStatus::Cancelled, $stale->fresh()->status);
        $this->assertSame(BookingStatus::Pending, $fresh->fresh()->status);
        $this->assertNull(currentHotel());
    }

    public function test_booking_reminders_run_per_hotel_with_the_correct_context(): void
    {
        $hotel = Team::factory()->create(['status' => HotelStatus::Active]);
        hotelContext()->set($hotel);

        $booking = Booking::factory()->create([
            'team_id' => $hotel->id,
            'status' => BookingStatus::Confirmed,
            'reminder_sent_at' => null,
            'check_in' => now()->addHours(24)->toDateString(),
            'check_out' => now()->addHours(24)->addDays(2)->toDateString(),
        ]);

        hotelContext()->clear();
        (new SendBookingReminders)->handle();

        $this->assertNotNull($booking->fresh()->reminder_sent_at);
        $this->assertNull(currentHotel());
    }
}
