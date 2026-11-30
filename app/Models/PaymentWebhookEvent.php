<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\PaymentProvider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentWebhookEvent extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'provider', 'event_id', 'payload', 'signature_valid',
        'processed_at', 'error',
    ];

    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }
}
