<?php

namespace Database\Factories;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => currentHotel()?->id ?? Team::factory(),
            'reference' => 'PAY-'.fake()->unique()->bothify('??????????'),
            'payable_type' => null,
            'payable_id' => null,
            'payment_gateway_id' => null,
            'provider' => PaymentProvider::Paystack,
            'gateway_reference' => fake()->bothify('??????-??????'),
            'amount' => fake()->numberBetween(10, 400) * 1000,
            'fee' => 0,
            'currency' => 'NGN',
            'status' => PaymentStatus::Successful,
            'channel' => 'online',
            'method' => null,
            'raw_response' => null,
            'paid_at' => now(),
            'created_by' => null,
        ];
    }

    public function withStatus(PaymentStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'paid_at' => $status->isSuccessful() ? now() : null,
        ]);
    }
}
