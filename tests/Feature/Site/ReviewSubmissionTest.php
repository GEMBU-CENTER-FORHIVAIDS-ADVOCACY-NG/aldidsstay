<?php

namespace Tests\Feature\Site;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_checked_out_booking_guest_can_submit_review(): void
    {
        $hotel = Team::factory()->create(['slug' => 'review-hotel']);
        $guest = Guest::create(['team_id' => $hotel->id, 'full_name' => 'Guest', 'email' => 'guest@example.com']);
        $type = RoomType::factory()->create(['team_id' => $hotel->id]);
        $room = Room::factory()->create(['team_id' => $hotel->id, 'room_type_id' => $type->id]);
        $booking = Booking::factory()->create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id, 'room_id' => $room->id,
            'reference' => 'BK-REV1', 'status' => BookingStatus::CheckedOut,
        ]);

        $this->post(route('public.review.store', $hotel->slug), [
            'name' => 'Guest',
            'email' => 'guest@example.com',
            'rating' => 5,
            'comment' => 'Great stay, very clean.',
            'booking_reference' => 'BK-REV1',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'team_id' => $hotel->id,
            'booking_id' => $booking->id,
            'is_approved' => false,
            'author_email' => 'guest@example.com',
        ]);
    }

    public function test_review_requires_eligible_booking_or_order(): void
    {
        $hotel = Team::factory()->create(['slug' => 'review-nope']);

        $this->post(route('public.review.store', $hotel->slug), [
            'name' => 'Guest',
            'email' => 'guest@example.com',
            'rating' => 4,
            'comment' => 'Trying without eligibility.',
        ])->assertSessionHasErrors('booking_reference');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_duplicate_booking_review_is_rejected(): void
    {
        $hotel = Team::factory()->create(['slug' => 'review-dup']);
        $guest = Guest::create(['team_id' => $hotel->id, 'full_name' => 'Guest', 'email' => 'guest@example.com']);
        $type = RoomType::factory()->create(['team_id' => $hotel->id]);
        $room = Room::factory()->create(['team_id' => $hotel->id, 'room_type_id' => $type->id]);
        $booking = Booking::factory()->create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id, 'room_id' => $room->id,
            'reference' => 'BK-DUP1', 'status' => BookingStatus::CheckedOut,
        ]);
        Review::create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id, 'booking_id' => $booking->id,
            'reviewable_type' => Booking::class, 'reviewable_id' => $booking->id,
            'author_name' => 'Guest', 'author_email' => 'guest@example.com',
            'rating' => 5, 'comment' => 'First review.', 'is_approved' => true,
        ]);

        $this->post(route('public.review.store', $hotel->slug), [
            'name' => 'Guest',
            'email' => 'guest@example.com',
            'rating' => 4,
            'comment' => 'Second review attempt.',
            'booking_reference' => 'BK-DUP1',
        ])->assertSessionHasErrors('booking_reference');
    }

    public function test_completed_order_guest_can_submit_review(): void
    {
        $hotel = Team::factory()->create(['slug' => 'review-order']);
        $guest = Guest::create(['team_id' => $hotel->id, 'full_name' => 'Guest', 'email' => 'food@example.com']);
        $order = Order::factory()->create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id,
            'order_number' => 'ORD-REV1', 'status' => OrderStatus::Served,
        ]);

        $this->post(route('public.review.store', $hotel->slug), [
            'name' => 'Guest',
            'email' => 'food@example.com',
            'rating' => 4,
            'comment' => 'Food was excellent.',
            'order_number' => 'ORD-REV1',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', ['order_id' => $order->id, 'is_approved' => false]);
    }
}
