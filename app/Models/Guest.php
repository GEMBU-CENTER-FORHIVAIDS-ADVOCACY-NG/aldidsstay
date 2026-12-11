<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Support\HotelStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Guest extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'user_id', 'full_name', 'phone', 'email', 'id_type',
        'id_number', 'address', 'nationality', 'notes', 'id_photo_path', 'is_active',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function idPhotoUrl(): ?string
    {
        return HotelStorage::url($this->id_photo_path, $this->team_id);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
