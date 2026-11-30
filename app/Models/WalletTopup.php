<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\WalletTopupStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class WalletTopup extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'wallet_id', 'payment_id', 'amount', 'bonus_amount', 'status',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'status' => WalletTopupStatus::class,
        ];
    }
}
