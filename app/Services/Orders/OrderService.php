<?php

namespace App\Services\Orders;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\InventoryItem;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Models\Review;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\LowStockAlert;
use App\Notifications\ReviewInvite;
use App\Services\Messaging\SmsService;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * @param  array{
     *     type: string,
     *     channel: string,
     *     restaurant_table_id?: int|null,
     *     guest_id?: int|null,
     *     booking_id?: int|null,
     *     notes?: string|null,
     *     discount?: numeric,
     *     items: array<int, array{menu_item_id: int, quantity: int, notes?: string|null}>
     * }  $data
     */
    public function create(array $data, ?User $actor): Order
    {
        $type = OrderType::from($data['type']);
        $channel = OrderChannel::from($data['channel']);

        abort_unless(count($data['items']) > 0, 422, 'Add at least one item to the order.');

        if ($channel === OrderChannel::Pos) {
            $shift = PosShift::query()->findOrFail($data['shift_id'] ?? 0);

            abort_unless($shift->isOpen(), 422, 'Open a POS shift before taking orders.');
            abort_unless((int) $shift->team_id === (int) currentHotelId(), 422, 'The shift does not belong to this hotel.');
        }

        $tableId = $data['restaurant_table_id'] ?? null;

        if ($tableId !== null) {
            $table = RestaurantTable::query()->findOrFail($tableId);
            abort_unless($table->is_active, 422, 'That table is not active.');

            if ($type === OrderType::DineIn) {
                $occupied = Order::query()
                    ->where('restaurant_table_id', $tableId)
                    ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Delivered, OrderStatus::Cancelled])
                    ->exists();

                if ($occupied) {
                    throw ValidationException::withMessages([
                        'restaurant_table_id' => 'That table already has an active order.',
                    ]);
                }
            }
        }

        if ($type === OrderType::RoomService) {
            $booking = Booking::query()->findOrFail($data['booking_id'] ?? 0);

            abort_unless($booking->status === BookingStatus::CheckedIn, 422, 'Room service requires a checked-in booking.');
        }

        return DB::transaction(function () use ($data, $type, $channel, $actor): Order {
            $ids = collect($data['items'])->pluck('menu_item_id')->all();
            $items = MenuItem::query()
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            $lines = collect($data['items'])->map(function (array $line) use ($items) {
                $item = $items->get($line['menu_item_id']);

                if ($item === null || ! $item->is_available) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more menu items are unavailable.',
                    ]);
                }

                $quantity = max(1, (int) $line['quantity']);
                if (! $item->isInStock($quantity)) {
                    throw ValidationException::withMessages([
                        'items' => $item->name.' is out of stock (available: '.(float) ($item->stock_quantity ?? 0).').',
                    ]);
                }

                return [
                    'menu_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_price' => $item->price,
                    'notes' => $line['notes'] ?? null,
                    'line_total' => round((float) $item->price * $quantity, 2),
                ];
            });

            $subtotal = round((float) $lines->sum('line_total'), 2);
            $discount = min($subtotal, max(0, round((float) ($data['discount'] ?? 0), 2)));
            $hotel = currentHotel();
            $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
            $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));
            $showTax = (bool) ($hotel?->show_tax ?? true);
            $showServiceCharge = (bool) ($hotel?->show_service_charge ?? true);
            $tax = $showTax ? round(($subtotal - $discount) * $taxPercent / 100, 2) : 0.0;
            $serviceCharge = $showServiceCharge ? round(($subtotal - $discount) * $servicePercent / 100, 2) : 0.0;

            $tip = max(0, round((float) ($data['tip'] ?? 0), 2));

            $order = Order::create([
                'order_number' => $this->generateNumber(),
                'guest_id' => $data['guest_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'user_id' => $data['user_id'] ?? null,
                'booking_id' => $data['booking_id'] ?? null,
                'restaurant_table_id' => $data['restaurant_table_id'] ?? null,
                'type' => $type,
                'channel' => $channel,
                'status' => OrderStatus::Pending,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => $tax,
                'service_charge' => $serviceCharge,
                'tip' => $tip,
                'total' => round($subtotal - $discount + $tax + $serviceCharge + $tip, 2),
                'notes' => $data['notes'] ?? null,
                'waiter_id' => $channel === OrderChannel::Pos ? $actor?->id : null,
                'shift_id' => $data['shift_id'] ?? null,
            ]);

            foreach ($lines as $line) {
                $orderItem = $order->items()->create([
                    'team_id' => $order->team_id,
                    'menu_item_id' => $line['menu_item_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'notes' => $line['notes'],
                ]);

                $menuItem = MenuItem::query()->whereKey($line['menu_item_id'])->lockForUpdate()->first();
                if ($menuItem && $menuItem->track_stock && $menuItem->stock_quantity !== null) {
                    $balance = round(max(0, (float) $menuItem->stock_quantity - (float) $line['quantity']), 3);
                    $menuItem->forceFill([
                        'stock_quantity' => $balance,
                        'is_available' => $balance > 0 ? $menuItem->is_available : false,
                    ])->save();

                    if ($menuItem->isLowStock()) {
                        $this->alertLowStock($order, $menuItem->name, $balance.($menuItem->stock_unit ?? ''));
                    }
                }

                // Deduct linked inventory ingredients (stock ledger) when configured.
                if ($menuItem) {
                    $ingredients = $menuItem->ingredients()->get();
                    // Backward compat: fall back to legacy single link.
                    if ($ingredients->isEmpty() && $menuItem->inventory_item_id && $menuItem->inventory_consumption !== null) {
                        $ingredients = collect([(object) [
                            'inventory_item_id' => $menuItem->inventory_item_id,
                            'quantity' => $menuItem->inventory_consumption,
                        ]]);
                    }

                    foreach ($ingredients as $ingredient) {
                        $inv = InventoryItem::query()->whereKey($ingredient->inventory_item_id)->lockForUpdate()->first();
                        if (! $inv || (int) $inv->team_id !== (int) $order->team_id) {
                            continue;
                        }
                        $deduct = round((float) $ingredient->quantity * (float) $line['quantity'], 3);
                        $balance = round((float) $inv->current_stock - $deduct, 3);
                        if ($balance < 0) {
                            throw ValidationException::withMessages([
                                'items' => $menuItem->name.' cannot be ordered: insufficient '.$inv->name.' stock (need '.$deduct.' '.$inv->unit.', have '.(float) $inv->current_stock.').',
                            ]);
                        }
                        $inv->forceFill(['current_stock' => $balance])->save();
                        StockMovement::create([
                            'team_id' => $order->team_id,
                            'inventory_item_id' => $inv->id,
                            'type' => 'sale',
                            'quantity' => -$deduct,
                            'balance_after' => $balance,
                            'reason' => 'Order '.$order->order_number.' · '.$menuItem->name,
                            'source_type' => $orderItem->getMorphClass(),
                            'source_id' => $orderItem->id,
                            'created_by' => $actor?->id,
                        ]);

                        if ($inv->isLowStock()) {
                            $this->alertLowStock($order, $inv->name, $balance.' '.$inv->unit);
                        }
                    }
                }
            }

            AuditLog::create([
                'team_id' => $order->team_id,
                'user_id' => $actor?->id,
                'action' => 'orders.created',
                'description' => 'Created order '.$order->order_number.'.',
                'meta' => ['order_id' => $order->id, 'channel' => $channel->value],
                'ip' => request()->ip(),
            ]);

            return $order;
        });
    }

    /** @param array<int, array{menu_item_id: int, quantity: int, notes?: string|null}> $items */
    public function addItems(Order $order, array $items, User $actor): Order
    {
        abort_unless(count($items) > 0, 422, 'Add at least one item to the order.');
        abort_unless(
            in_array($order->status, [OrderStatus::Pending, OrderStatus::Preparing, OrderStatus::Held], true),
            422,
            'Items can only be added to an open order.',
        );
        abort_if($order->paidAmount() > 0.01, 422, 'Items cannot be added after payment has been taken.');

        return DB::transaction(function () use ($order, $items, $actor): Order {
            $ids = collect($items)->pluck('menu_item_id')->all();
            $menuItems = MenuItem::query()->whereIn('id', $ids)->get()->keyBy('id');

            $addedSubtotal = 0.0;

            foreach ($items as $line) {
                $menuItem = $menuItems->get($line['menu_item_id']);
                abort_unless($menuItem !== null && $menuItem->is_available, 422, 'One or more menu items are unavailable.');

                $quantity = max(1, (int) $line['quantity']);
                abort_unless($menuItem->isInStock($quantity), 422, $menuItem->name.' is out of stock.');

                $orderItem = $order->items()->create([
                    'team_id' => $order->team_id,
                    'menu_item_id' => $menuItem->id,
                    'quantity' => $quantity,
                    'unit_price' => $menuItem->price,
                    'notes' => $line['notes'] ?? null,
                ]);

                $addedSubtotal += round((float) $menuItem->price * $quantity, 2);

                $locked = MenuItem::query()->whereKey($menuItem->id)->lockForUpdate()->first();
                if ($locked && $locked->track_stock && $locked->stock_quantity !== null) {
                    $balance = round(max(0, (float) $locked->stock_quantity - (float) $quantity), 3);
                    $locked->forceFill([
                        'stock_quantity' => $balance,
                        'is_available' => $balance > 0 ? $locked->is_available : false,
                    ])->save();
                }

                if ($locked) {
                    foreach ($locked->ingredients()->get() as $ingredient) {
                        $inv = InventoryItem::query()->whereKey($ingredient->inventory_item_id)->lockForUpdate()->first();
                        if (! $inv || (int) $inv->team_id !== (int) $order->team_id) {
                            continue;
                        }
                        $deduct = round((float) $ingredient->quantity * (float) $quantity, 3);
                        $balance = round((float) $inv->current_stock - $deduct, 3);
                        abort_if($balance < 0, 422, $menuItem->name.' cannot be ordered: insufficient '.$inv->name.' stock.');
                        $inv->forceFill(['current_stock' => $balance])->save();
                        StockMovement::create([
                            'team_id' => $order->team_id,
                            'inventory_item_id' => $inv->id,
                            'type' => 'sale',
                            'quantity' => -$deduct,
                            'balance_after' => $balance,
                            'reason' => 'Order '.$order->order_number.' · '.$menuItem->name,
                            'source_type' => $orderItem->getMorphClass(),
                            'source_id' => $orderItem->id,
                            'created_by' => $actor->id,
                        ]);
                    }
                }
            }

            $hotel = $order->hotel ?? currentHotel();
            $subtotal = round((float) $order->subtotal + $addedSubtotal, 2);
            $discount = (float) $order->discount;
            $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
            $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));
            $tax = ($hotel?->show_tax ?? true) ? round(($subtotal - $discount) * $taxPercent / 100, 2) : 0.0;
            $serviceCharge = ($hotel?->show_service_charge ?? true) ? round(($subtotal - $discount) * $servicePercent / 100, 2) : 0.0;

            $order->forceFill([
                'subtotal' => $subtotal,
                'tax' => $tax,
                'service_charge' => $serviceCharge,
                'total' => round($subtotal - $discount + $tax + $serviceCharge + (float) $order->tip, 2),
            ])->save();

            AuditLog::create([
                'team_id' => $order->team_id,
                'user_id' => $actor->id,
                'action' => 'orders.items_added',
                'description' => 'Added items to order '.$order->order_number.'.',
                'meta' => ['order_id' => $order->id, 'added_subtotal' => $addedSubtotal],
                'ip' => request()->ip(),
            ]);

            return $order->fresh() ?? $order;
        });
    }

    private function alertLowStock(Order $order, string $itemName, string $balance): void
    {
        $hotel = $order->hotel;

        AuditLog::create([
            'team_id' => $order->team_id,
            'user_id' => null,
            'action' => 'inventory.low_stock',
            'description' => 'Low stock alert: '.$itemName.' ('.$balance.').',
            'meta' => ['item' => $itemName, 'balance' => $balance, 'order_id' => $order->id],
            'ip' => request()->ip(),
        ]);

        if ($hotel !== null) {
            $staff = $hotel->members()
                ->wherePivotIn('role', [TeamRole::Owner->value, TeamRole::Manager->value])
                ->get();

            if ($staff->isNotEmpty()) {
                Notification::send($staff, new LowStockAlert($itemName, $balance, (int) $hotel->id, $hotel->name));
            }
        }
    }

    public function mergeInto(Order $target, Order $source, User $actor): Order
    {
        abort_unless($target->team_id === $source->team_id, 422, 'Orders from different hotels cannot be merged.');
        abort_unless($target->id !== $source->id, 422, 'Choose a different order to merge.');
        abort_unless($target->isOpenForEditing(), 422, 'The destination order is closed.');
        abort_unless($source->isOpenForEditing(), 422, 'Only open orders can be merged.');
        abort_if($source->paidAmount() > 0.01, 422, 'A paid order cannot be merged. Settle or void it first.');

        return DB::transaction(function () use ($target, $source, $actor): Order {
            $source->items()->update(['order_id' => $target->id]);

            $this->recalculate($target, round((float) $target->subtotal + (float) $source->subtotal, 2));

            AuditLog::create([
                'team_id' => $target->team_id,
                'user_id' => $actor->id,
                'action' => 'orders.merged',
                'description' => 'Merged order '.$source->order_number.' into '.$target->order_number.'.',
                'meta' => ['target_id' => $target->id, 'source_id' => $source->id],
                'ip' => request()->ip(),
            ]);

            $source->forceFill(['status' => OrderStatus::Cancelled])->save();
            $source->delete();

            return $target->fresh() ?? $target;
        });
    }

    /**
     * Split selected items off an open order into a new order (split bill).
     *
     * @param  array<int, array{order_item_id: int, quantity: int}>  $lines
     */
    public function splitItems(Order $order, array $lines, User $actor): Order
    {
        abort_unless($order->isOpenForEditing(), 422, 'Items can only be split from an open order.');
        abort_if($order->paidAmount() > 0.01, 422, 'Items cannot be split after payment has been taken.');
        abort_unless(count($lines) > 0, 422, 'Choose at least one item to split.');

        return DB::transaction(function () use ($order, $lines, $actor): Order {
            $moved = [];
            $movedSubtotal = 0.0;

            foreach ($lines as $line) {
                $item = $order->items()->whereKey($line['order_item_id'])->first();
                abort_unless($item !== null, 422, 'One of the selected items is not on this order.');

                $quantity = (int) $line['quantity'];
                abort_unless($quantity >= 1 && $quantity <= (int) $item->quantity, 422, 'Split quantity must be between 1 and '.$item->quantity.'.');

                $moved[] = [
                    'menu_item_id' => $item->menu_item_id,
                    'quantity' => $quantity,
                    'unit_price' => $item->unit_price,
                    'notes' => $item->notes,
                ];
                $movedSubtotal += round((float) $item->unit_price * $quantity, 2);

                if ($quantity === (int) $item->quantity) {
                    $item->delete();
                } else {
                    $item->forceFill(['quantity' => (int) $item->quantity - $quantity])->save();
                }
            }

            abort_unless($order->items()->exists(), 422, 'Split at least one item must remain on the original order.');

            $newOrder = Order::create([
                'order_number' => $this->generateNumber(),
                'guest_id' => $order->guest_id,
                'customer_id' => $order->customer_id,
                'user_id' => $order->user_id,
                'booking_id' => $order->booking_id,
                'restaurant_table_id' => $order->restaurant_table_id,
                'type' => $order->type,
                'channel' => $order->channel,
                'status' => $order->status === OrderStatus::Held ? OrderStatus::Pending : $order->status,
                'subtotal' => $movedSubtotal,
                'discount' => 0,
                'tax' => 0,
                'service_charge' => 0,
                'total' => $movedSubtotal,
                'notes' => $order->notes,
                'waiter_id' => $order->waiter_id,
                'shift_id' => $order->shift_id,
            ]);

            foreach ($moved as $line) {
                $newOrder->items()->create([
                    'team_id' => $newOrder->team_id,
                    ...$line,
                ]);
            }

            $this->recalculate($order, round((float) $order->subtotal - $movedSubtotal, 2));
            $this->recalculate($newOrder, $movedSubtotal);

            AuditLog::create([
                'team_id' => $order->team_id,
                'user_id' => $actor->id,
                'action' => 'orders.split',
                'description' => 'Split items from order '.$order->order_number.' into '.$newOrder->order_number.'.',
                'meta' => ['source_id' => $order->id, 'new_order_id' => $newOrder->id],
                'ip' => request()->ip(),
            ]);

            return $newOrder->fresh() ?? $newOrder;
        });
    }

    public function removeItem(Order $order, OrderItem $item, User $actor): void
    {
        abort_unless($item->order_id === $order->id, 422, 'That item is not on this order.');
        abort_unless($order->isOpenForEditing(), 422, 'Items can only be voided on an open order.');
        abort_if($order->paidAmount() > 0.01, 422, 'Items cannot be voided after payment has been taken.');

        DB::transaction(function () use ($order, $item, $actor): void {
            $lineTotal = round((float) $item->unit_price * (float) $item->quantity, 2);

            $menuItem = $item->menuItem;
            if ($menuItem !== null && $menuItem->track_stock && $menuItem->stock_quantity !== null) {
                $locked = MenuItem::query()->whereKey($menuItem->id)->lockForUpdate()->first();
                if ($locked) {
                    $balance = round((float) $locked->stock_quantity + (float) $item->quantity, 3);
                    $locked->forceFill([
                        'stock_quantity' => $balance,
                        'is_available' => $balance > 0 ? true : $locked->is_available,
                    ])->save();
                }
            }

            if ($menuItem !== null) {
                foreach ($menuItem->ingredients()->get() as $ingredient) {
                    $inv = InventoryItem::query()->whereKey($ingredient->inventory_item_id)->lockForUpdate()->first();
                    if (! $inv || (int) $inv->team_id !== (int) $order->team_id) {
                        continue;
                    }
                    $qty = round((float) $ingredient->quantity * (float) $item->quantity, 3);
                    $balance = round((float) $inv->current_stock + $qty, 3);
                    $inv->forceFill(['current_stock' => $balance])->save();
                    StockMovement::create([
                        'team_id' => $order->team_id,
                        'inventory_item_id' => $inv->id,
                        'type' => 'in',
                        'quantity' => $qty,
                        'balance_after' => $balance,
                        'reason' => 'Voided item on order '.$order->order_number,
                        'source_type' => $item->getMorphClass(),
                        'source_id' => $item->id,
                        'created_by' => $actor->id,
                    ]);
                }
            }

            $item->delete();
            $this->recalculate($order, round((float) $order->subtotal - $lineTotal, 2));

            AuditLog::create([
                'team_id' => $order->team_id,
                'user_id' => $actor->id,
                'action' => 'orders.item_voided',
                'description' => 'Voided an item on order '.$order->order_number.' ('.$lineTotal.').',
                'meta' => ['order_id' => $order->id, 'order_item_id' => $item->id],
                'ip' => request()->ip(),
            ]);
        });
    }

    private function recalculate(Order $order, float $subtotal): void
    {
        $hotel = $order->hotel ?? currentHotel();
        $discount = min((float) $order->discount, $subtotal);
        $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
        $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));
        $tax = ($hotel?->show_tax ?? true) ? round(($subtotal - $discount) * $taxPercent / 100, 2) : 0.0;
        $serviceCharge = ($hotel?->show_service_charge ?? true) ? round(($subtotal - $discount) * $servicePercent / 100, 2) : 0.0;

        $order->forceFill([
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'service_charge' => $serviceCharge,
            'total' => round($subtotal - $discount + $tax + $serviceCharge + (float) $order->tip, 2),
        ])->save();
    }

    public function updateStatus(Order $order, OrderStatus $status, User $actor): void
    {
        $transitions = [
            OrderStatus::Pending->value => [OrderStatus::Preparing, OrderStatus::Held, OrderStatus::Cancelled],
            OrderStatus::Held->value => [OrderStatus::Pending, OrderStatus::Cancelled],
            OrderStatus::Preparing->value => [OrderStatus::Ready, OrderStatus::Held, OrderStatus::Cancelled],
            OrderStatus::Ready->value => [OrderStatus::Served, OrderStatus::Delivered],
            OrderStatus::Served->value => [],
            OrderStatus::Delivered->value => [],
            OrderStatus::Cancelled->value => [],
        ];

        $current = $order->status;

        if (! in_array($status, $transitions[$current->value] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => 'That status change is not allowed from '.$current->label().'.',
            ]);
        }

        DB::transaction(function () use ($order, $status, $actor): void {
            // Restock when an order is cancelled (only from pending/preparing).
            if ($status === OrderStatus::Cancelled) {
                $order->loadMissing('items.menuItem');
                foreach ($order->items as $line) {
                    $menuItem = $line->menuItem;
                    if (! $menuItem) {
                        continue;
                    }

                    if ($menuItem->track_stock && $menuItem->stock_quantity !== null) {
                        $locked = MenuItem::query()->whereKey($menuItem->id)->lockForUpdate()->first();
                        if ($locked) {
                            $balance = round((float) $locked->stock_quantity + (float) $line->quantity, 3);
                            $locked->forceFill([
                                'stock_quantity' => $balance,
                                'is_available' => $balance > 0 ? true : $locked->is_available,
                            ])->save();
                        }
                    }

                    $ingredients = $menuItem->ingredients()->get();
                    if ($ingredients->isEmpty() && $menuItem->inventory_item_id && $menuItem->inventory_consumption !== null) {
                        $ingredients = collect([(object) [
                            'inventory_item_id' => $menuItem->inventory_item_id,
                            'quantity' => $menuItem->inventory_consumption,
                        ]]);
                    }
                    foreach ($ingredients as $ingredient) {
                        $inv = InventoryItem::query()->whereKey($ingredient->inventory_item_id)->lockForUpdate()->first();
                        if (! $inv || (int) $inv->team_id !== (int) $order->team_id) {
                            continue;
                        }
                        $qty = round((float) $ingredient->quantity * (float) $line->quantity, 3);
                        $balance = round((float) $inv->current_stock + $qty, 3);
                        $inv->forceFill(['current_stock' => $balance])->save();
                        StockMovement::create([
                            'team_id' => $order->team_id,
                            'inventory_item_id' => $inv->id,
                            'type' => 'in',
                            'quantity' => $qty,
                            'balance_after' => $balance,
                            'reason' => 'Cancelled order '.$order->order_number.' · '.$menuItem->name,
                            'source_type' => $line->getMorphClass(),
                            'source_id' => $line->id,
                            'created_by' => $actor->id,
                        ]);
                    }
                }
            }

            $order->forceFill(['status' => $status])->save();
        });

        AuditLog::create([
            'team_id' => $order->team_id,
            'user_id' => $actor->id,
            'action' => 'orders.status_changed',
            'description' => 'Order '.$order->order_number.' moved to '.$status->label().'.',
            'meta' => ['order_id' => $order->id, 'status' => $status->value],
            'ip' => request()->ip(),
        ]);

        if ($status === OrderStatus::Ready) {
            $order->loadMissing(['guest', 'user', 'hotel']);
            app(SmsService::class)->sendSms(
                $order->guest?->phone ?? $order->user?->phone,
                "Your order {$order->order_number} at {$order->hotel?->name} is ready.",
            );
        }

        if (in_array($status, [OrderStatus::Served, OrderStatus::Delivered], true)) {
            $this->sendReviewInvite($order);
        }
    }

    /**
     * @param  array{
     *     method: string,
     *     amount: numeric,
     *     reference?: string|null,
     *     booking_id?: int|null,
     *     wallet_id?: int|null
     * }  $data
     */
    public function takePayment(Order $order, array $data, ?User $actor): void
    {
        $method = $data['method'];
        $amount = round((float) $data['amount'], 2);
        $outstanding = $order->outstandingAmount();
        $change = 0.0;

        if ($outstanding <= 0) {
            throw ValidationException::withMessages(['amount' => 'This order is already fully paid.']);
        }

        if ($method === PaymentProvider::Cash->value && $amount >= $outstanding) {
            $change = round($amount - $outstanding, 2);
            $amount = $outstanding;
        } elseif ($amount <= 0 || $amount > $outstanding + 0.01) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount between 0.01 and '.number_format($outstanding, 2).'.',
            ]);
        }

        if ($method === PaymentProvider::Wallet->value) {
            $wallet = null;

            if (! empty($data['wallet_id'])) {
                $wallet = Wallet::query()->findOrFail($data['wallet_id']);
            }

            $this->payments->payOrderWithWallet(
                order: $order,
                amount: $amount,
                actor: $actor,
                wallet: $wallet,
                reference: $data['reference'] ?? null,
            );

            return;
        }

        $reference = $data['reference'] ?? null;
        $booking = null;

        if ($method === 'room') {
            $booking = Booking::query()
                ->whereKey($data['booking_id'] ?? 0)
                ->where('status', BookingStatus::CheckedIn)
                ->firstOrFail();

            BookingCharge::create([
                'team_id' => $order->team_id,
                'booking_id' => $booking->id,
                'description' => 'Restaurant order '.$order->order_number,
                'amount' => $amount,
                'source' => 'restaurant',
                'posted_by' => $actor?->id,
            ]);

            $reference = $booking->reference;

            $booking->room?->update(['status' => RoomStatus::Occupied]);
        }

        $order->payments()->create([
            'team_id' => $order->team_id,
            'method' => $method,
            'amount' => $amount,
            'reference' => $reference,
            'received_by' => $actor?->id,
            'paid_at' => now(),
        ]);

        $order->forceFill(['cashier_id' => $actor?->id])->save();

        AuditLog::create([
            'team_id' => $order->team_id,
            'user_id' => $actor?->id,
            'action' => 'orders.payment_taken',
            'description' => 'Recorded '.$method.' payment of '.number_format($amount, 2).' for order '.$order->order_number.'.',
            'meta' => ['order_id' => $order->id, 'method' => $method, 'amount' => $amount, 'change' => $change],
            'ip' => request()->ip(),
        ]);
    }

    private function sendReviewInvite(Order $order): void
    {
        $order->loadMissing('hotel');
        $guest = $order->guest()->withoutGlobalScopes()->first();
        $user = $order->user()->withoutGlobalScopes()->first();

        if (Review::withoutHotelScope()->where('order_id', $order->id)->exists()) {
            return;
        }

        $email = $guest?->email ?? $user?->email;
        if (! $email) {
            return;
        }

        $notifiable = $user ?? Notification::route('mail', $email);
        $notifiable->notify(new ReviewInvite($order));
    }

    private function generateNumber(): string
    {
        do {
            $number = 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));
        } while (Order::withoutHotelScope()->where('order_number', $number)->exists());

        return $number;
    }
}
