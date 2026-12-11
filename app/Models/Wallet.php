<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\WalletStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'user_id', 'guest_id', 'customer_id', 'currency', 'balance', 'status', 'freeze_reason',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function topups(): HasMany
    {
        return $this->hasMany(WalletTopup::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(WalletAdjustment::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(WalletWithdrawal::class);
    }

    public function isActive(): bool
    {
        return $this->status === WalletStatus::Active;
    }

    protected function casts(): array
    {
        return [
            'status' => WalletStatus::class,
            'balance' => 'decimal:2',
        ];
    }
}
