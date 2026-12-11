<?php

namespace Database\Factories;

use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomRateOverride>
 */
class RoomRateOverrideFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;

        return [
            'team_id' => $teamId,
            'room_type_id' => RoomType::factory()->create(['team_id' => $teamId]),
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'nightly_rate' => fake()->numberBetween(50, 300) * 1000,
            'label' => 'Seasonal rate',
        ];
    }
}
