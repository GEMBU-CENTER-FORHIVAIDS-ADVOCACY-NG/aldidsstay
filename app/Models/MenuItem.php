<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Concerns\GeneratesUniqueHotelSlugs;
use App\Support\HotelStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use BelongsToHotel, GeneratesUniqueHotelSlugs, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::bootGeneratesUniqueHotelSlugs();
    }

    protected $fillable = [
        'team_id', 'category_id', 'name', 'slug', 'description', 'price',
        'image_path', 'is_available', 'is_featured', 'dietary_tags', 'preparation_time',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function imageUrl(): ?string
    {
        return HotelStorage::url($this->image_path, $this->team_id);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'dietary_tags' => 'array',
        ];
    }
}
