<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\User;
use App\Models\Wallet;

class WalletPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageWallet, TeamPermission::ViewReports]);
    }

    public function view(User $user, Wallet $wallet): bool
    {
        if ($this->owns($user, $wallet)) {
            return true;
        }

        return $this->canAny($user, $wallet, [TeamPermission::ManageWallet, TeamPermission::ViewReports]);
    }

    public function update(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    public function credit(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    public function debit(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    public function freeze(User $user, Wallet $wallet): bool
    {
        return $this->allowed($user, $wallet, TeamPermission::ManageWallet);
    }

    private function owns(User $user, Wallet $wallet): bool
    {
        if ($wallet->user_id === $user->id) {
            return true;
        }

        return $wallet->guest?->user_id === $user->id;
    }
}
