<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'room_type_id', 'number', 'floor', 'status', 'notes',
        'synced_from_online_at', 'pushed_online_at',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function isAvailable(): bool
    {
        return $this->status === RoomStatus::Available;
    }

    protected function casts(): array
    {
        return [
            'status' => RoomStatus::class,
            'synced_from_online_at' => 'datetime',
            'pushed_online_at' => 'datetime',
        ];
    }
}
