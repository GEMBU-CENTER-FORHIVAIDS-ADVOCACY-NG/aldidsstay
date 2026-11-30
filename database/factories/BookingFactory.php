<?php

namespace Database\Factories;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $guest = Guest::factory()->create(['team_id' => $teamId]);
        $room = Room::factory()->create(['team_id' => $teamId]);
        $checkIn = fake()->dateTimeBetween('-10 days', '+30 days');
        $checkOut = (clone $checkIn)->modify('+'.fake()->numberBetween(1, 7).' days');
        $total = fake()->numberBetween(25, 400) * 1000;

        return [
            'team_id' => $teamId,
            'reference' => 'HTL-'.fake()->unique()->bothify('????????'),
            'guest_id' => $guest->id,
            'user_id' => null,
            'room_id' => $room->id,
            'check_in' => $checkIn->format('Y-m-d'),
            'check_out' => $checkOut->format('Y-m-d'),
            'adults' => fake()->numberBetween(1, 3),
            'children' => fake()->numberBetween(0, 2),
            'subtotal' => $total,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'total' => $total,
            'deposit_paid' => 0,
            'status' => BookingStatus::Pending,
            'source' => BookingSource::Online,
            'notes' => null,
            'internal_notes' => null,
            'created_by' => null,
        ];
    }

    public function withStatus(BookingStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
