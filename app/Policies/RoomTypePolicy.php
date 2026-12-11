<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\RoomType;
use App\Models\User;

class RoomTypePolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, RoomType $roomType): bool
    {
        return $this->canAny($user, $roomType, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, RoomType $roomType): bool
    {
        return $this->allowed($user, $roomType, TeamPermission::ManageSettings);
    }

    public function delete(User $user, RoomType $roomType): bool
    {
        return $this->allowed($user, $roomType, TeamPermission::ManageSettings);
    }
}
