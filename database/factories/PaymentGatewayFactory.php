<?php

namespace Database\Factories;

use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Models\PaymentGateway;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PaymentGateway>
 */
class PaymentGatewayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_'.fake()->bothify('????????????'),
            'secret_key' => 'sk_test_'.fake()->bothify('????????????'),
            'webhook_secret' => fake()->sha256(),
            'encryption_key' => null,
            'extra' => null,
        ];
    }

    public function provider(PaymentProvider $provider): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => $provider,
        ]);
    }

    public function mode(PaymentMode $mode): static
    {
        return $this->state(fn (array $attributes) => [
            'mode' => $mode,
        ]);
    }
}
