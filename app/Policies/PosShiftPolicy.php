<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\PosShift;
use App\Models\Team;
use App\Models\User;

class PosShiftPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user, currentHotel(), TeamPermission::ManageShifts)
            || $this->canManage($user, currentHotel(), TeamPermission::TakeRestaurantPayments);
    }

    public function manage(User $user, ?PosShift $shift = null): bool
    {
        return $this->canManage($user, $shift?->hotel ?? currentHotel(), TeamPermission::ManageShifts);
    }

    public function view(User $user, PosShift $shift): bool
    {
        return $this->inHotel($user, $shift) && $this->viewAny($user);
    }

    private function canManage(User $user, ?Team $hotel, TeamPermission $permission): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $hotel !== null
            && $user->belongsToTeam($hotel)
            && $user->hasTeamPermission($hotel, $permission);
    }
}
