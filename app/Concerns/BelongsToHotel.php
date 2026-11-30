<?php

namespace App\Concerns;

use App\Models\Team;
use App\Scopes\HotelScope;
use App\Support\HotelContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Add to every model that belongs to a hotel (Team).
 *
 * - automatically fills team_id from the active hotel context on create
 * - applies a global scope so records never cross hotel boundaries
 * - scopes implicit route binding so a guessed id from another hotel 404s
 */
trait BelongsToHotel
{
    protected static function bootBelongsToHotel(): void
    {
        static::creating(function (Model $model): void {
            if ($model->team_id === null && app(HotelContext::class)->hasHotel()) {
                $model->team_id = app(HotelContext::class)->id();
            }
        });

        static::addGlobalScope(new HotelScope);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    /**
     * Escape hatch for platform administrators and system reports only.
     */
    public static function withoutHotelScope(): Builder
    {
        return static::withoutGlobalScope(HotelScope::class);
    }

    /**
     * Ensure route-model binding can never load another hotel's record.
     *
     * @param  \Illuminate\Contracts\Database\Eloquent\Builder  $query
     * @param  mixed  $value
     * @return \Illuminate\Contracts\Database\Eloquent\Builder
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $query = parent::resolveRouteBindingQuery($query, $value, $field);

        $context = app(HotelContext::class);

        if (! $context->isPlatformWide() && $context->hasHotel()) {
            $query->where($this->qualifyColumn('team_id'), $context->id());
        }

        return $query;
    }
}
