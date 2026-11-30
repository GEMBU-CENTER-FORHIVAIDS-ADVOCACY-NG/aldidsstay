<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Booking;
use App\Models\User;

class BookingPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Booking $booking): bool
    {
        return $this->inHotel($user, $booking);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageBookings);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $this->allowed($user, $booking, TeamPermission::ManageBookings);
    }

    public function checkIn(User $user, Booking $booking): bool
    {
        return $this->allowed($user, $booking, TeamPermission::CheckInGuests);
    }

    public function manageFolio(User $user, Booking $booking): bool
    {
        return $this->allowed($user, $booking, TeamPermission::ManageFolio);
    }

    public function delete(User $user, Booking $booking): bool
    {
        return $this->allowed($user, $booking, TeamPermission::ApproveVoids);
    }
}
