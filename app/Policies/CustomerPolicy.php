<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Customer;
use App\Models\User;

class CustomerPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageBookings, TeamPermission::TakeOrders, TeamPermission::ViewReports]);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->canAny($user, $customer, [TeamPermission::ManageBookings, TeamPermission::TakeOrders, TeamPermission::ViewReports]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::TakeOrders)
            || $this->canCreateInCurrentHotel($user, TeamPermission::ManageBookings)
            || $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->allowed($user, $customer, TeamPermission::TakeOrders)
            || $this->allowed($user, $customer, TeamPermission::ManageBookings)
            || $this->allowed($user, $customer, TeamPermission::ManageSettings);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $this->allowed($user, $customer, TeamPermission::ManageSettings);
    }
}
