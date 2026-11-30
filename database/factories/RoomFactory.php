<?php

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;

        return [
            'team_id' => $teamId,
            'room_type_id' => RoomType::factory()->create(['team_id' => $teamId])->id,
            'number' => (string) fake()->unique()->numberBetween(100, 99999),
            'floor' => (string) fake()->numberBetween(1, 20),
            'status' => RoomStatus::Available,
            'notes' => null,
        ];
    }

    public function withStatus(RoomStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
