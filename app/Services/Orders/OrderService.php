<?php

namespace App\Services\Orders;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\RoomStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Models\Review;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\ReviewInvite;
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
    public function create(array $data, User $actor): Order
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

                return [
                    'menu_item_id' => $item->id,
                    'quantity' => max(1, (int) $line['quantity']),
                    'unit_price' => $item->price,
                    'notes' => $line['notes'] ?? null,
                    'line_total' => round((float) $item->price * max(1, (int) $line['quantity']), 2),
                ];
            });

            $subtotal = round((float) $lines->sum('line_total'), 2);
            $discount = min($subtotal, max(0, round((float) ($data['discount'] ?? 0), 2)));
            $hotel = currentHotel();
            $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
            $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));
            $tax = round(($subtotal - $discount) * $taxPercent / 100, 2);
            $serviceCharge = round(($subtotal - $discount) * $servicePercent / 100, 2);

            $order = Order::create([
                'order_number' => $this->generateNumber(),
                'guest_id' => $data['guest_id'] ?? null,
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
                'total' => round($subtotal - $discount + $tax + $serviceCharge, 2),
                'notes' => $data['notes'] ?? null,
                'waiter_id' => $channel === OrderChannel::Pos ? $actor->id : null,
                'shift_id' => $data['shift_id'] ?? null,
            ]);

            foreach ($lines as $line) {
                $order->items()->create([
                    'team_id' => $order->team_id,
                    'menu_item_id' => $line['menu_item_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'notes' => $line['notes'],
                ]);
            }

            AuditLog::create([
                'team_id' => $order->team_id,
                'user_id' => $actor->id,
                'action' => 'orders.created',
                'description' => 'Created order '.$order->order_number.'.',
                'meta' => ['order_id' => $order->id, 'channel' => $channel->value],
                'ip' => request()->ip(),
            ]);

            return $order;
        });
    }

    public function updateStatus(Order $order, OrderStatus $status, User $actor): void
    {
        $transitions = [
            OrderStatus::Pending->value => [OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Preparing->value => [OrderStatus::Ready, OrderStatus::Cancelled],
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

        $order->forceFill(['status' => $status])->save();

        AuditLog::create([
            'team_id' => $order->team_id,
            'user_id' => $actor->id,
            'action' => 'orders.status_changed',
            'description' => 'Order '.$order->order_number.' moved to '.$status->label().'.',
            'meta' => ['order_id' => $order->id, 'status' => $status->value],
            'ip' => request()->ip(),
        ]);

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
     *     wallet_id?: int|null,
     *     pin?: string|null
     * }  $data
     */
    public function takePayment(Order $order, array $data, User $actor): void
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
                pin: $data['pin'] ?? null,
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
                'posted_by' => $actor->id,
            ]);

            $reference = $booking->reference;

            $booking->room?->update(['status' => RoomStatus::Occupied]);
        }

        $order->payments()->create([
            'team_id' => $order->team_id,
            'method' => $method,
            'amount' => $amount,
            'reference' => $reference,
            'received_by' => $actor->id,
            'paid_at' => now(),
        ]);

        $order->forceFill(['cashier_id' => $actor->id])->save();

        AuditLog::create([
            'team_id' => $order->team_id,
            'user_id' => $actor->id,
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
