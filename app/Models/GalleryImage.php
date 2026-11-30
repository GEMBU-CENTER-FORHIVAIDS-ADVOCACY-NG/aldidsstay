<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GalleryImage extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = ['team_id', 'path', 'caption', 'sort_order'];

    public function url(): string
    {
        return asset('storage/'.$this->path);
    }
}
