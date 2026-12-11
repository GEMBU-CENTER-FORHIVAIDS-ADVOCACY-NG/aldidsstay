<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Offer;
use App\Models\User;

class OfferPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function view(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer, TeamPermission::ManageSettings);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer, TeamPermission::ManageSettings);
    }

    public function delete(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer, TeamPermission::ManageSettings);
    }
}
