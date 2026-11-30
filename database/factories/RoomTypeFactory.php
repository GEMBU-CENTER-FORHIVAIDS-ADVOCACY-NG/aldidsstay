<?php

namespace Database\Factories;

use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\RoomType>
 */
class RoomTypeFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->randomElement([
            'Deluxe Room', 'Standard Room', 'Executive Suite', 'Presidential Suite',
            'Twin Room', 'Family Room', 'Superior Room', 'Junior Suite',
        ]).' '.fake()->unique()->numberBetween(1, 999999);

        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'base_price' => fake()->numberBetween(25, 400) * 1000,
            'capacity' => fake()->numberBetween(1, 6),
            'bed_type' => fake()->randomElement(['Single', 'Double', 'Queen', 'King']),
            'size' => fake()->numberBetween(20, 90),
            'amenities' => ['Wi-Fi', 'Air conditioning', 'Flat-screen TV'],
            'is_active' => true,
        ];
    }
}
