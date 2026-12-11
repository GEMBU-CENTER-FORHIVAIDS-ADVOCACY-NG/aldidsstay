<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomRateOverride extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'room_type_id', 'starts_on', 'ends_on', 'nightly_rate', 'label',
        'synced_from_online_at', 'pushed_online_at',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'nightly_rate' => 'decimal:2',
            'synced_from_online_at' => 'datetime',
            'pushed_online_at' => 'datetime',
        ];
    }
}
