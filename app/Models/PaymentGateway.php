<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'provider', 'mode', 'is_enabled', 'is_default',
        'public_key', 'secret_key', 'webhook_secret', 'encryption_key', 'extra',
    ];

    /**
     * Never expose secrets in arrays, logs or Inertia props.
     *
     * @var array<int, string>
     */
    protected $hidden = ['secret_key', 'webhook_secret', 'encryption_key'];

    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'mode' => PaymentMode::class,
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'encryption_key' => 'encrypted',
            'extra' => 'array',
        ];
    }
}
