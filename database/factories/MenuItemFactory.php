<?php

namespace Database\Factories;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MenuItem>
 */
class MenuItemFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $category = MenuCategory::factory()->create(['team_id' => $teamId]);
        $name = fake()->unique()->words(2, true).' '.fake()->unique()->numberBetween(1, 9999);

        return [
            'team_id' => $teamId,
            'category_id' => $category->id,
            'name' => ucfirst($name),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'price' => fake()->numberBetween(5, 80) * 500,
            'image_path' => null,
            'is_available' => true,
            'is_featured' => fake()->boolean(20),
            'dietary_tags' => [fake()->randomElement(['vegetarian', 'spicy', 'gluten-free'])],
            'preparation_time' => fake()->numberBetween(5, 40),
        ];
    }
}
