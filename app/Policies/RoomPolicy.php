<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Room;
use App\Models\User;

class RoomPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, Room $room): bool
    {
        return $this->canAny($user, $room, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, Room $room): bool
    {
        return $this->allowed($user, $room, TeamPermission::ManageSettings);
    }

    public function delete(User $user, Room $room): bool
    {
        return $this->allowed($user, $room, TeamPermission::ManageSettings);
    }
}
