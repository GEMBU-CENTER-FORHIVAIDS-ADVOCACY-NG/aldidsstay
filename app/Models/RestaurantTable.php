<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantTable extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = ['team_id', 'name', 'capacity', 'location', 'is_active'];

    public function reservations(): HasMany
    {
        return $this->hasMany(TableReservation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
