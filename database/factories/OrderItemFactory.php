<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrderItem>
 */
class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        $teamId = currentHotel()?->id ?? Team::factory()->create()->id;
        $order = Order::factory()->create(['team_id' => $teamId]);
        $menuItem = MenuItem::factory()->create(['team_id' => $teamId]);

        return [
            'team_id' => $teamId,
            'order_id' => $order->id,
            'menu_item_id' => $menuItem->id,
            'quantity' => fake()->numberBetween(1, 5),
            'unit_price' => $menuItem->price,
            'notes' => null,
        ];
    }
}
