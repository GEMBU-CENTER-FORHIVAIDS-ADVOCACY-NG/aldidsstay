<?php

namespace Database\Factories;

use App\Models\LoyaltyAccount;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyAccount>
 */
class LoyaltyAccountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'user_id' => User::factory(),
            'points_balance' => 0,
            'lifetime_points' => 0,
        ];
    }
}
