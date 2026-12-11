<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Review;
use App\Models\User;

class ReviewPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function view(User $user, Review $review): bool
    {
        return $this->allowed($user, $review, TeamPermission::ManageSettings);
    }

    public function update(User $user, Review $review): bool
    {
        return $this->allowed($user, $review, TeamPermission::ManageSettings);
    }

    public function delete(User $user, Review $review): bool
    {
        return $this->allowed($user, $review, TeamPermission::ManageSettings);
    }
}
