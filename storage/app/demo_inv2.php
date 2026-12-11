<?php
$t = \App\Models\Team::where('slug','gechaan-house-of-hope')->firstOrFail();
app(\App\Support\HotelContext::class)->set($t);
$actor = \App\Models\User::findOrFail(1);
$tomatoes = \App\Models\InventoryItem::withoutGlobalScopes()->where('team_id',$t->id)->where('sku','INV-TOMATO')->firstOrFail();
$menu = \App\Models\MenuItem::withoutGlobalScopes()->where('team_id',$t->id)->where('name','Jollof rice & charred prawns')->firstOrFail();

$before = (float) $tomatoes->fresh()->current_stock;
$order = app(\App\Services\Orders\OrderService::class)->create([
    'type' => \App\Enums\OrderType::DineIn->value,
    'channel' => \App\Enums\OrderChannel::Online->value,
    'restaurant_table_id' => null,
    'guest_id' => null,
    'customer_id' => null,
    'user_id' => null,
    'booking_id' => null,
    'notes' => 'Inventory demo order (pending, shows stock deduction)',
    'discount' => 0,
    'items' => [
        ['menu_item_id' => $menu->id, 'quantity' => 1, 'notes' => null],
    ],
], $actor);
$after = (float) $tomatoes->fresh()->current_stock;

echo "PENDING_ORDER={$order->order_number} id={$order->id} status={$order->status->value} qty=1\n";
echo "TOMATO_BEFORE={$before}\n";
echo "TOMATO_AFTER={$after}\n";
