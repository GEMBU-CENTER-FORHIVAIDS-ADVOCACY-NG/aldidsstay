<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use App\Concerns\GeneratesUniqueHotelSlugs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuCategory extends Model
{
    use BelongsToHotel, GeneratesUniqueHotelSlugs, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::bootGeneratesUniqueHotelSlugs();
    }

    protected $fillable = [
        'team_id', 'name', 'slug', 'description', 'sort_order', 'is_active',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'category_id')->orderBy('name');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
