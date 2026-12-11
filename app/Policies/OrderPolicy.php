<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Order;
use App\Models\User;

class OrderPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::TakeOrders, TeamPermission::PrepareOrders, TeamPermission::TakeRestaurantPayments, TeamPermission::ViewReports]);
    }

    public function view(User $user, Order $order): bool
    {
        return $this->canAny($user, $order, [TeamPermission::TakeOrders, TeamPermission::PrepareOrders, TeamPermission::TakeRestaurantPayments, TeamPermission::ViewReports]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::TakeOrders);
    }

    public function update(User $user, Order $order): bool
    {
        return $this->allowed($user, $order, TeamPermission::TakeOrders);
    }

    public function prepare(User $user, Order $order): bool
    {
        return $this->allowed($user, $order, TeamPermission::PrepareOrders);
    }

    public function takePayment(User $user, Order $order): bool
    {
        return $this->allowed($user, $order, TeamPermission::TakeRestaurantPayments);
    }

    public function delete(User $user, Order $order): bool
    {
        return $this->allowed($user, $order, TeamPermission::ApproveVoids);
    }
}
