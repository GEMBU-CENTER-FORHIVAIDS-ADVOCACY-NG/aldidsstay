<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\MenuItem;
use App\Models\User;

class MenuItemPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, MenuItem $item): bool
    {
        return $this->canAny($user, $item, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, MenuItem $item): bool
    {
        return $this->allowed($user, $item, TeamPermission::ManageSettings);
    }

    public function delete(User $user, MenuItem $item): bool
    {
        return $this->allowed($user, $item, TeamPermission::ManageSettings);
    }
}
