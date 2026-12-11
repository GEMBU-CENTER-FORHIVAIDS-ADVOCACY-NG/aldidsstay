<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\RoomRateOverride;
use App\Models\User;

class RoomRateOverridePolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, RoomRateOverride $rate): bool
    {
        return $this->canAny($user, $rate, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, RoomRateOverride $rate): bool
    {
        return $this->allowed($user, $rate, TeamPermission::ManageSettings);
    }

    public function delete(User $user, RoomRateOverride $rate): bool
    {
        return $this->allowed($user, $rate, TeamPermission::ManageSettings);
    }
}
