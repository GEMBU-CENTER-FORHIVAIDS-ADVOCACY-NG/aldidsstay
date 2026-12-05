<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReviewInvite;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_sends_review_invite_to_booking_guest(): void
    {
        Notification::fake();
        $hotel = Team::factory()->create();
        $manager = User::factory()->create();
        $hotel->members()->attach($manager->id, ['role' => 'manager']);
        $guest = Guest::create(['team_id' => $hotel->id, 'full_name' => 'Guest', 'email' => 'guest@example.com']);
        $type = RoomType::factory()->create(['team_id' => $hotel->id]);
        $room = Room::factory()->create(['team_id' => $hotel->id, 'room_type_id' => $type->id]);
        $booking = Booking::factory()->create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id, 'room_id' => $room->id,
            'status' => BookingStatus::CheckedIn,
        ]);

        $this->actingAs($manager)
            ->post(route('admin.bookings.check-out', [$hotel->slug, $booking->id]))
            ->assertRedirect();

        Notification::assertSentOnDemand(ReviewInvite::class, function ($notification, $channels, $notifiable) {
            return ($notifiable->routes['mail'] ?? null) === 'guest@example.com';
        });
    }

    public function test_completed_order_sends_review_invite(): void
    {
        Notification::fake();
        $hotel = Team::factory()->create();
        $actor = User::factory()->create();
        $hotel->members()->attach($actor->id, ['role' => 'manager']);
        $guest = Guest::create(['team_id' => $hotel->id, 'full_name' => 'Guest', 'email' => 'food@example.com']);
        $order = Order::factory()->create([
            'team_id' => $hotel->id, 'guest_id' => $guest->id, 'status' => OrderStatus::Ready,
        ]);

        app(OrderService::class)->updateStatus($order, OrderStatus::Served, $actor);

        Notification::assertSentOnDemand(ReviewInvite::class);
    }
}
