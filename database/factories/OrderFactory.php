<?php

namespace Database\Factories;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $table = RestaurantTable::factory()->create(['team_id' => $teamId]);
        $total = fake()->numberBetween(10, 150) * 500;

        return [
            'team_id' => $teamId,
            'order_number' => 'ORD-'.fake()->unique()->bothify('????????'),
            'guest_id' => null,
            'user_id' => null,
            'booking_id' => null,
            'restaurant_table_id' => $table->id,
            'type' => OrderType::DineIn,
            'channel' => OrderChannel::Online,
            'status' => OrderStatus::Pending,
            'subtotal' => $total,
            'discount' => 0,
            'tax' => 0,
            'service_charge' => 0,
            'total' => $total,
            'notes' => null,
            'waiter_id' => null,
            'cashier_id' => null,
            'shift_id' => null,
        ];
    }

    public function withStatus(OrderStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
