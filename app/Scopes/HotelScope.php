<?php

namespace App\Scopes;

use App\Support\HotelContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every tenant model to the active hotel. When no hotel is active,
 * queries return nothing rather than leaking another hotel's records.
 */
class HotelScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(HotelContext::class);

        if ($context->isPlatformWide()) {
            return;
        }

        $column = $model->qualifyColumn('team_id');
        $hotelId = $context->id();

        if ($hotelId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($column, $hotelId);
    }
}
