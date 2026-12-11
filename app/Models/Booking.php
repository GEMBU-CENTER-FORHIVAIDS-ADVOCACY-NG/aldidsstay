<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Booking extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'reference', 'guest_id', 'user_id', 'room_id', 'offer_id', 'check_in',
        'check_out', 'adults', 'children', 'subtotal', 'discount', 'promo_code', 'tax',
        'service_charge', 'total', 'deposit_paid', 'status', 'source', 'notes',
        'internal_notes', 'created_by', 'checked_in_at', 'checked_out_at', 'cancelled_at',
        'reminder_sent_at', 'synced_from_online_at', 'pushed_online_at',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BookingCharge::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function nights(): int
    {
        return max(1, $this->check_in->diffInDays($this->check_out));
    }

    public function outstandingAmount(): float
    {
        $charges = (float) $this->charges()->sum('amount');

        return round((float) $this->total + $charges - (float) $this->deposit_paid, 2);
    }

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'total' => 'decimal:2',
            'deposit_paid' => 'decimal:2',
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'synced_from_online_at' => 'datetime',
            'pushed_online_at' => 'datetime',
        ];
    }
}
