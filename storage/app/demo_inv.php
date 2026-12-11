<?php
$t = \App\Models\Team::where('slug','gechaan-house-of-hope')->firstOrFail();
app(\App\Support\HotelContext::class)->set($t);
$actor = \App\Models\User::findOrFail(1);

$tomatoes = \App\Models\InventoryItem::withoutGlobalScopes()->where('team_id',$t->id)->where('sku','INV-TOMATO')->firstOrFail();
$menu = \App\Models\MenuItem::withoutGlobalScopes()->where('team_id',$t->id)->where('name','Jollof rice & charred prawns')->firstOrFail();
$menu->forceFill(['inventory_item_id' => $tomatoes->id, 'inventory_consumption' => 0.250, 'track_stock' => false])->save();

$before = (float) $tomatoes->fresh()->current_stock;

// Create an order (2 portions -> deduct 0.5 kg tomatoes)
$order = app(\App\Services\Orders\OrderService::class)->create([
    'type' => \App\Enums\OrderType::DineIn->value,
    'channel' => \App\Enums\OrderChannel::Online->value,
    'restaurant_table_id' => null,
    'guest_id' => null,
    'customer_id' => null,
    'user_id' => null,
    'booking_id' => null,
    'notes' => 'Inventory demo order (auto-created)',
    'discount' => 0,
    'items' => [
        ['menu_item_id' => $menu->id, 'quantity' => 2, 'notes' => null],
    ],
], $actor);

$afterCreate = (float) $tomatoes->fresh()->current_stock;

// Cancel to restock
app(\App\Services\Orders\OrderService::class)->updateStatus($order->fresh(), \App\Enums\OrderStatus::Cancelled, $actor);
$afterCancel = (float) $tomatoes->fresh()->current_stock;

echo "MENU={$menu->name} (id={$menu->id})\n";
echo "LINKED_INVENTORY={$tomatoes->name} (id={$tomatoes->id}) consumption_per_unit={$menu->fresh()->inventory_consumption}\n";
echo "TOMATO_BEFORE={$before}\n";
echo "ORDER={$order->order_number} id={$order->id} qty=2 deducted=0.500\n";
echo "TOMATO_AFTER_CREATE={$afterCreate}\n";
echo "TOMATO_AFTER_CANCEL={$afterCancel}\n";

$movements = \App\Models\StockMovement::withoutGlobalScopes()->where('team_id',$t->id)->where('inventory_item_id',$tomatoes->id)->latest()->limit(4)->get();
foreach ($movements as $m) {
    echo "MOVE id={$m->id} type={$m->type} qty={$m->quantity} bal={$m->balance_after} reason={$m->reason}\n";
}
