<?php

namespace Database\Factories;

use App\Enums\WalletStatus;
use App\Models\Guest;
use App\Models\Team;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Wallet>
 */
class WalletFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $guest = Guest::factory()->create(['team_id' => $teamId]);

        return [
            'team_id' => $teamId,
            'user_id' => null,
            'guest_id' => $guest->id,
            'currency' => 'NGN',
            'balance' => 0,
            'status' => WalletStatus::Active,
            'pin_hash' => null,
            'pin_attempts' => 0,
            'locked_until' => null,
        ];
    }

    public function withStatus(WalletStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
