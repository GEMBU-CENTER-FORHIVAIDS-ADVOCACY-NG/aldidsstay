<?php

namespace Database\Factories;

use App\Enums\HousekeepingStatus;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HousekeepingTask>
 */
class HousekeepingTaskFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;

        return [
            'team_id' => $teamId,
            'room_id' => Room::factory()->create(['team_id' => $teamId]),
            'booking_id' => null,
            'assigned_to' => null,
            'status' => HousekeepingStatus::Pending,
            'priority' => 'normal',
            'notes' => fake()->sentence(),
            'due_at' => now()->addHours(4),
            'created_by' => null,
        ];
    }
}
