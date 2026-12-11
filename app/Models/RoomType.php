<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Concerns\GeneratesUniqueHotelSlugs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomType extends Model
{
    use BelongsToHotel, GeneratesUniqueHotelSlugs, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::bootGeneratesUniqueHotelSlugs();
    }

    protected $fillable = [
        'team_id', 'name', 'slug', 'description', 'base_price', 'capacity',
        'bed_type', 'size', 'amenities', 'is_active',
        'synced_from_online_at', 'pushed_online_at',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(RoomImage::class)->orderBy('sort_order');
    }

    public function hotelAmenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'amenity_room_type')
            ->withPivot('team_id')
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'amenities' => 'array',
            'is_active' => 'boolean',
            'synced_from_online_at' => 'datetime',
            'pushed_online_at' => 'datetime',
        ];
    }
}
