<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Support\HotelStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'category_id', 'name', 'slug', 'description', 'price',
        'image_path', 'is_available', 'is_featured', 'dietary_tags', 'preparation_time',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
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
