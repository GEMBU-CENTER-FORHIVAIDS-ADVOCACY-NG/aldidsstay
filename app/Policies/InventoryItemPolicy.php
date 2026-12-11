<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\InventoryItem;
use App\Models\User;

class InventoryItemPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        $hotel = currentHotel();
        if ($user->isSuperAdmin()) {
            return $hotel !== null;
        }

        return $hotel !== null
            && $user->belongsToTeam($hotel)
            && ($user->hasTeamPermission($hotel, TeamPermission::ManageSettings)
                || $user->hasTeamPermission($hotel, TeamPermission::TakeOrders)
                || $user->hasTeamPermission($hotel, TeamPermission::PrepareOrders));
    }

    public function view(User $user, InventoryItem $item): bool
    {
        return $this->inHotel($user, $item) && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, InventoryItem $item): bool
    {
        return $this->allowed($user, $item, TeamPermission::ManageSettings);
    }

    public function delete(User $user, InventoryItem $item): bool
    {
        return $this->allowed($user, $item, TeamPermission::ManageSettings);
    }
}
