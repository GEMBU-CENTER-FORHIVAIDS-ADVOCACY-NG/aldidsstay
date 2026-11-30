<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Support\HotelStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomImage extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = ['team_id', 'room_type_id', 'path', 'sort_order'];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function url(): string
    {
        return HotelStorage::url($this->path, $this->team_id) ?? '';
    }
}
