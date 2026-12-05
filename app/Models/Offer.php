<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Concerns\GeneratesUniqueHotelSlugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Offer extends Model
{
    use BelongsToHotel, GeneratesUniqueHotelSlugs, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::bootGeneratesUniqueHotelSlugs();
    }

    protected $fillable = [
        'team_id', 'title', 'slug', 'code', 'description', 'discount_percent',
        'discount_type', 'discount_amount', 'min_total', 'max_discount',
        'max_uses', 'used_count', 'starts_at', 'ends_at', 'is_active',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'));
    }

    public function discountFor(float $subtotal): float
    {
        if ($this->min_total !== null && $subtotal < (float) $this->min_total) {
            return 0.0;
        }

        $discount = $this->discount_type === 'fixed'
            ? (float) ($this->discount_amount ?? 0)
            : round($subtotal * ((float) ($this->discount_percent ?? 0)) / 100, 2);

        if ($this->max_discount !== null) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(max(0, min($discount, $subtotal)), 2);
    }

    public function isActiveNow(?Carbon $at = null): bool
    {
        $at ??= now();

        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at && $at->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at && $at->gt($this->ends_at)) {
            return false;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }

        return true;
    }

    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'min_total' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
