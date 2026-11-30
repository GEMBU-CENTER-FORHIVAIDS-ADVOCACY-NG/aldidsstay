<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\TableReservation;
use App\Models\User;

class TableReservationPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TableReservation $reservation): bool
    {
        return $this->inHotel($user, $reservation);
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
