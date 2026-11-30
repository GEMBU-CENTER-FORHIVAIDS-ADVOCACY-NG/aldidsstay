<?php

namespace Database\Factories;

use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Models\Team;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\WalletTransaction>
 */
class WalletTransactionFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $wallet = Wallet::factory()->create(['team_id' => $teamId]);
        $amount = fake()->numberBetween(5, 100) * 1000;

        return [
            'team_id' => $teamId,
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::Credit,
            'category' => WalletTransactionCategory::Topup,
            'amount' => $amount,
            'balance_before' => 0,
            'balance_after' => $amount,
            'reference' => 'WTX-'.fake()->unique()->bothify('??????????'),
            'source_type' => null,
            'source_id' => null,
            'description' => fake()->sentence(),
            'meta' => null,
            'created_by' => null,
            'created_at' => now(),
        ];
    }
}
