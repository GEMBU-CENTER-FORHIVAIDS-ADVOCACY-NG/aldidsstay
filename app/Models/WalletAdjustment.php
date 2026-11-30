<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\WalletAdjustmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletAdjustment extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'wallet_id', 'type', 'amount', 'reason', 'requested_by',
        'approved_by', 'status',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => WalletAdjustmentStatus::class,
        ];
    }
}
