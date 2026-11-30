<?php

namespace App\Models;

use App\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Review extends Model
{
    use BelongsToHotel, HasFactory;

    protected $fillable = [
        'team_id', 'user_id', 'guest_id', 'author_name', 'reviewable_type',
        'reviewable_id', 'rating', 'comment', 'is_approved',
    ];

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    protected function casts(): array
    {
        return ['is_approved' => 'boolean'];
    }
}
