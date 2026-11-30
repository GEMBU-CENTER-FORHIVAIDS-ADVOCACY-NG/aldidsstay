<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\RefundDestination;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'payment_id', 'amount', 'reason', 'destination', 'wallet_id',
        'status', 'gateway_reference', 'processed_by', 'processed_at',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,
            'destination' => RefundDestination::class,
            'amount' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }
}
