<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only ledger. Never update or delete these rows; correct with reversals.
 */
class WalletTransaction extends Model
{
    use BelongsToHotel, HasFactory;

    /** Append-only: there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'team_id', 'wallet_id', 'type', 'category', 'amount', 'balance_before',
        'balance_after', 'reference', 'source_type', 'source_id', 'description',
        'meta', 'created_by',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return [
            'type' => WalletTransactionType::class,
            'category' => WalletTransactionCategory::class,
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
