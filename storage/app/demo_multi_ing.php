<?php
$t = \App\Models\Team::where('slug','gechaan-house-of-hope')->firstOrFail();
app(\App\Support\HotelContext::class)->set($t);
$actor = \App\Models\User::findOrFail(1);

$menu = \App\Models\MenuItem::withoutGlobalScopes()->where('team_id',$t->id)->where('name','Jollof rice & charred prawns')->firstOrFail();
$inv = \App\Models\InventoryItem::withoutGlobalScopes()->where('team_id',$t->id)->whereIn('sku',['INV-RICE-50','INV-OIL-25L','INV-CHICKEN','INV-TOMATO'])->get()->keyBy('sku');

$menu->ingredients()->delete();
$menu->ingredients()->createMany([
    ['inventory_item_id' => $inv['INV-RICE-50']->id, 'quantity' => 0.100],   // 0.1 bag
    ['inventory_item_id' => $inv['INV-OIL-25L']->id, 'quantity' => 0.050],   // 0.05 jerrycan
    ['inventory_item_id' => $inv['INV-CHICKEN']->id, 'quantity' => 0.250],   // 0.25 chicken
    ['inventory_item_id' => $inv['INV-TOMATO']->id, 'quantity' => 0.200],    // 0.2 kg
]);
$menu->forceFill(['inventory_item_id' => $inv['INV-RICE-50']->id, 'inventory_consumption' => 0.100])->save();

$before = $inv->map(fn($i)=> (float)$i->fresh()->current_stock);
$order = app(\App\Services\Orders\OrderService::class)->create([
    'type' => \App\Enums\OrderType::DineIn->value,
    'channel' => \App\Enums\OrderChannel::Online->value,
    'restaurant_table_id' => null,
    'guest_id' => null,
    'customer_id' => null,
    'user_id' => null,
    'booking_id' => null,
    'notes' => 'Multi-ingredient inventory demo (pending)',
    'discount' => 0,
    'items' => [
        ['menu_item_id' => $menu->id, 'quantity' => 2, 'notes' => null], // 2 plates
    ],
], $actor);
$after = $inv->map(fn($i)=> (float)$i->fresh()->current_stock);

echo "ORDER={$order->order_number} id={$order->id} status={$order->status->value} qty=2\n";
foreach (['INV-RICE-50','INV-OIL-25L','INV-CHICKEN','INV-TOMATO'] as $sku) {
    $i=$inv[$sku];
    echo $i->name." | before={$before[$sku]} after={$after[$sku]} deducted=".round($before[$sku]-$after[$sku],3)." {$i->unit}\n";
}
