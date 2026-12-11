<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ViewReports, TeamPermission::TakeHotelPayments, TeamPermission::TakeRestaurantPayments]);
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $this->inHotel($user, $payment)) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($payment->hotel !== null && (
                $user->hasTeamPermission($payment->hotel, TeamPermission::ViewReports)
                || $user->hasTeamPermission($payment->hotel, TeamPermission::TakeHotelPayments)
                || $user->hasTeamPermission($payment->hotel, TeamPermission::TakeRestaurantPayments)
            ));
    }

    public function create(User $user): bool
    {
        // Recording a payment here is the front-desk (hotel) folio flow;
        // restaurant order payments go through OrderPolicy::takePayment.
        return $this->canCreateInCurrentHotel($user, TeamPermission::TakeHotelPayments);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $this->allowed($user, $payment, TeamPermission::ApproveRefunds);
    }
}
