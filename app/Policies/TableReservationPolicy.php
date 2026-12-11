<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\TableReservation;
use App\Models\User;

class TableReservationPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::TakeOrders, TeamPermission::ManageBookings, TeamPermission::ViewReports]);
    }

    public function view(User $user, TableReservation $reservation): bool
    {
        return $this->canAny($user, $reservation, [TeamPermission::TakeOrders, TeamPermission::ManageBookings, TeamPermission::ViewReports]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::TakeOrders);
    }

    public function update(User $user, TableReservation $reservation): bool
    {
        return $this->allowed($user, $reservation, TeamPermission::TakeOrders);
    }

    public function delete(User $user, TableReservation $reservation): bool
    {
        return $this->allowed($user, $reservation, TeamPermission::TakeOrders);
    }
}
