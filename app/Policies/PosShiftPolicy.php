<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\PosShift;
use App\Models\User;

class PosShiftPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasHotelPermission(TeamPermission::ManageShifts, currentHotel())
            || $user->hasHotelPermission(TeamPermission::TakePayments, currentHotel());
    }

    public function manage(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasHotelPermission(TeamPermission::ManageShifts, currentHotel());
    }

    public function view(User $user, PosShift $shift): bool
    {
        return $this->inHotel($user, $shift) && $this->viewAny($user);
    }
}
