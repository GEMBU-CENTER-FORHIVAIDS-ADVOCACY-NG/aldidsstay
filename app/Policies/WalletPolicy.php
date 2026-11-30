<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\User;
use App\Models\Wallet;

class WalletPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * A user may see their own wallet; staff need the wallet permission.
     */
    public function view(User $user, Wallet $wallet): bool
    {
        if ($wallet->user_id !== null && $wallet->user_id === $user->id) {
            return true;
        }

        if (! $this->inHotel($user, $wallet)) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($wallet->hotel !== null && $user->hasTeamPermission($wallet->hotel, TeamPermission::ManageWallet));
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageWallet);
    }

    public function update(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    public function freeze(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    public function adjust(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }
}
