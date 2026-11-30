<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $this->inHotel($user, $payment)) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($payment->hotel !== null && $user->hasTeamPermission($payment->hotel, TeamPermission::ViewReports));
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::TakePayments);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $this->allowed($user, $payment, TeamPermission::ApproveRefunds);
    }
}
