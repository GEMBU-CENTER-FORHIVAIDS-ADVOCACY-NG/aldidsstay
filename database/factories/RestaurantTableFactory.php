<?php

namespace Database\Factories;

use App\Models\RestaurantTable;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\RestaurantTable>
 */
class RestaurantTableFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'name' => 'T'.fake()->unique()->numberBetween(1, 999),
            'capacity' => fake()->numberBetween(2, 10),
            'location' => fake()->randomElement(['Main hall', 'Patio', 'Private room', 'Rooftop']),
            'is_active' => true,
        ];
    }
}
