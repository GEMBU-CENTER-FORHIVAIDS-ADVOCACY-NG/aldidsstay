<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\WalletWithdrawalStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletWithdrawal extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'wallet_id', 'amount', 'status', 'bank_name',
        'account_number', 'account_name', 'reason', 'review_notes',
        'reviewed_by', 'reviewed_at', 'paid_at',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    protected function casts(): array
    {
        return [
            'status' => WalletWithdrawalStatus::class,
            'amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
