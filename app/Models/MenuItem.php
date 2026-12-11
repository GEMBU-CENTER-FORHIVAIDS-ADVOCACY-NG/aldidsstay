<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Concerns\GeneratesUniqueHotelSlugs;
use App\Enums\MenuStation;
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
        'image_path', 'is_available', 'track_stock', 'stock_quantity', 'low_stock_threshold',
        'inventory_item_id', 'inventory_consumption',
        'is_featured', 'dietary_tags', 'preparation_time', 'station', 'barcode',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(MenuItemIngredient::class);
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

    public function isInStock(int|float $quantity = 1): bool
    {
        if (! $this->track_stock) {
            return true;
        }

        if ($this->stock_quantity === null) {
            return true;
        }

        return (float) $this->stock_quantity >= (float) $quantity;
    }

    public function isLowStock(): bool
    {
        return $this->track_stock
            && $this->stock_quantity !== null
            && $this->low_stock_threshold !== null
            && (float) $this->stock_quantity <= (float) $this->low_stock_threshold;
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'track_stock' => 'boolean',
            'stock_quantity' => 'decimal:3',
            'low_stock_threshold' => 'decimal:3',
            'inventory_consumption' => 'decimal:3',
            'is_featured' => 'boolean',
            'dietary_tags' => 'array',
            'station' => MenuStation::class,
        ];
    }
}
