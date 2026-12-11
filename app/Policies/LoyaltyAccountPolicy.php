<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\LoyaltyAccount;
use App\Models\User;

class LoyaltyAccountPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageWallet, TeamPermission::ViewReports]);
    }

    public function view(User $user, LoyaltyAccount $account): bool
    {
        return $this->canAny($user, $account, [TeamPermission::ManageWallet, TeamPermission::ViewReports]);
    }

    public function update(User $user, LoyaltyAccount $account): bool
    {
        return $this->allowed($user, $account, TeamPermission::ManageWallet);
    }
}
