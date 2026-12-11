<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\MenuCategory;
use App\Models\User;

class MenuCategoryPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, MenuCategory $category): bool
    {
        return $this->canAny($user, $category, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, MenuCategory $category): bool
    {
        return $this->allowed($user, $category, TeamPermission::ManageSettings);
    }

    public function delete(User $user, MenuCategory $category): bool
    {
        return $this->allowed($user, $category, TeamPermission::ManageSettings);
    }
}
