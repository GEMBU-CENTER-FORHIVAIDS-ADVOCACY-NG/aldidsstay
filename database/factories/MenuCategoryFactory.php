<?php

namespace Database\Factories;

use App\Models\MenuCategory;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MenuCategory>
 */
class MenuCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->randomElement([
            'Starters', 'Main Courses', 'Desserts', 'Drinks', 'Breakfast', 'Snacks',
        ]).' '.fake()->unique()->numberBetween(1, 999999);

        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'sort_order' => fake()->numberBetween(0, 20),
            'is_active' => true,
        ];
    }
}
