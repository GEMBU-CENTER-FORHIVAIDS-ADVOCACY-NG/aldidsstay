<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableReservation extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'restaurant_table_id', 'guest_id', 'user_id', 'contact_name',
        'contact_phone', 'contact_email', 'reservation_date', 'reservation_time',
        'party_size', 'status', 'special_requests',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'reservation_date' => 'date',
            'status' => ReservationStatus::class,
        ];
    }
}
