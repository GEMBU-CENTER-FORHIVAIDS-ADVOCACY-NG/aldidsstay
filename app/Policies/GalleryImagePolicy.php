<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\GalleryImage;
use App\Models\User;

class GalleryImagePolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageSettings]);
    }

    public function view(User $user, GalleryImage $image): bool
    {
        return $this->canAny($user, $image, [TeamPermission::ManageSettings]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, GalleryImage $image): bool
    {
        return $this->allowed($user, $image, TeamPermission::ManageSettings);
    }

    public function delete(User $user, GalleryImage $image): bool
    {
        return $this->allowed($user, $image, TeamPermission::ManageSettings);
    }
}
