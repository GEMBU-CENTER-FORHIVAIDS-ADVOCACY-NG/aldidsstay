<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\RestaurantTable;
use App\Models\User;

class RestaurantTablePolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, RestaurantTable $table): bool
    {
        return $this->canAny($user, $table, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, RestaurantTable $table): bool
    {
        return $this->allowed($user, $table, TeamPermission::ManageSettings);
    }

    public function delete(User $user, RestaurantTable $table): bool
    {
        return $this->allowed($user, $table, TeamPermission::ManageSettings);
    }
}
