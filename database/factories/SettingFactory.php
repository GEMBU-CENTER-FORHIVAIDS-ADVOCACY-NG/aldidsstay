<?php

namespace Database\Factories;

use App\Models\Setting;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Setting>
 */
class SettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'key' => fake()->unique()->slug(2),
            'value' => ['enabled' => true],
        ];
    }
}
