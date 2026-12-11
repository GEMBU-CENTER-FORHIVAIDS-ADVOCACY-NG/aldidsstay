<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'order_number', 'guest_id', 'customer_id', 'user_id', 'booking_id',
        'restaurant_table_id', 'type', 'channel', 'status', 'subtotal',
        'discount', 'tax', 'service_charge', 'tip', 'total', 'notes', 'waiter_id',
        'cashier_id', 'shift_id', 'synced_from_online_at', 'pushed_online_at',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    public function onlinePayments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function paidAmount(): float
    {
        $offline = (float) $this->payments()->sum('amount');
        $online = (float) $this->onlinePayments()
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->sum('amount');

        return round($offline + $online, 2);
    }

    public function outstandingAmount(): float
    {
        return max(0, round((float) $this->total - $this->paidAmount(), 2));
    }

    public function isOpenForEditing(): bool
    {
        return in_array($this->status, [OrderStatus::Pending, OrderStatus::Preparing, OrderStatus::Held], true);
    }

    public function isFullyPaid(): bool
    {
        return $this->outstandingAmount() <= 0.01;
    }

    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'channel' => OrderChannel::class,
            'status' => OrderStatus::class,
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tip' => 'decimal:2',
            'total' => 'decimal:2',
            'synced_from_online_at' => 'datetime',
            'pushed_online_at' => 'datetime',
        ];
    }
}
