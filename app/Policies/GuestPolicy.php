<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Guest;
use App\Models\User;

class GuestPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Guest $guest): bool
    {
        return $this->inHotel($user, $guest);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageBookings);
    }

    public function update(User $user, Guest $guest): bool
    {
        return $this->allowed($user, $guest, TeamPermission::ManageBookings);
    }

    public function delete(User $user, Guest $guest): bool
    {
        return $this->allowed($user, $guest, TeamPermission::ManageSettings);
    }
}
