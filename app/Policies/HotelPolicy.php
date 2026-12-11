<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared authorization helpers for hotel-scoped resources.
 *
 * A user may only act on a record if they belong to that record's hotel, and
 * their membership role in that hotel grants the required permission. The
 * check is always made against the record's hotel, never the user's currently
 * selected hotel, so a stale context cannot grant cross-hotel access.
 */
abstract class HotelPolicy
{
    protected function inHotel(User $user, Model $model): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($model->team_id === null) {
            return false;
        }

        return $user->teams()->where('teams.id', $model->team_id)->exists();
    }

    protected function allowed(User $user, Model $model, TeamPermission $permission): bool
    {
        if (! $this->inHotel($user, $model)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $hotel = $model->hotel;

        return $hotel !== null && $user->hasTeamPermission($hotel, $permission);
    }

    /**
     * Whether the user holds any of the given permissions in the current
     * hotel (used for list/index visibility — staff only see the sections
     * their role actually belongs to).
     *
     * @param  array<int, TeamPermission>  $permissions
     */
    protected function canAnyInCurrentHotel(User $user, array $permissions): bool
    {
        $hotel = currentHotel();

        if ($user->isSuperAdmin()) {
            return $hotel !== null;
        }

        return $hotel !== null
            && $user->belongsToTeam($hotel)
            && collect($permissions)->contains(
                fn (TeamPermission $permission) => $user->hasTeamPermission($hotel, $permission),
            );
    }

    /**
     * Record-level version of canAnyInCurrentHotel: the record must belong
     * to the user's hotel and the user must hold one of the permissions
     * there (per-hotel overrides included).
     *
     * @param  array<int, TeamPermission>  $permissions
     */
    protected function canAny(User $user, Model $model, array $permissions): bool
    {
        if (! $this->inHotel($user, $model)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $hotel = $model->hotel;

        return $hotel !== null && collect($permissions)->contains(
            fn (TeamPermission $permission) => $user->hasTeamPermission($hotel, $permission),
        );
    }

    /**
     * Authorize creation against the hotel in the current context.
     */
    protected function canCreateInCurrentHotel(User $user, TeamPermission $permission, $hotel = null): bool
    {
        $hotel ??= currentHotel();

        if ($user->isSuperAdmin()) {
            return $hotel !== null;
        }

        return $hotel !== null
            && $user->belongsToTeam($hotel)
            && $user->hasTeamPermission($hotel, $permission);
    }
}
