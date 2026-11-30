<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'reference', 'payable_type', 'payable_id', 'payment_gateway_id',
        'provider', 'gateway_reference', 'amount', 'fee', 'currency', 'status',
        'channel', 'method', 'raw_response', 'paid_at', 'created_by',
    ];

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function isSuccessful(): bool
    {
        return $this->status?->isSuccessful() ?? false;
    }

    public function maskedGatewayReference(): ?string
    {
        $reference = $this->gateway_reference;

        return $reference ? substr($reference, 0, 4).str_repeat('•', 4).substr($reference, -4) : null;
    }

    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'raw_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }
}
