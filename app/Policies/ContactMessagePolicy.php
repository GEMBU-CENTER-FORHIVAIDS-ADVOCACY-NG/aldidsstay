<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\ContactMessage;
use App\Models\User;

class ContactMessagePolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageSettings);
    }

    public function view(User $user, ContactMessage $message): bool
    {
        return $this->allowed($user, $message, TeamPermission::ManageSettings);
    }

    public function update(User $user, ContactMessage $message): bool
    {
        return $this->allowed($user, $message, TeamPermission::ManageSettings);
    }

    public function delete(User $user, ContactMessage $message): bool
    {
        return $this->allowed($user, $message, TeamPermission::ManageSettings);
    }
}
