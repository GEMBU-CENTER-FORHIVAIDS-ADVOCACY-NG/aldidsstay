<?php

namespace Database\Factories;

use App\Models\Guest;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Guest>
 */
class GuestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'user_id' => null,
            'full_name' => fake()->name(),
            'phone' => fake()->unique()->numerify('080########'),
            'email' => fake()->unique()->safeEmail(),
            'id_type' => fake()->randomElement(['passport', 'national_id', 'drivers_license']),
            'id_number' => strtoupper(fake()->bothify('??#######')),
            'address' => fake()->address(),
            'nationality' => fake()->country(),
            'notes' => null,
            'is_active' => true,
        ];
    }
}
