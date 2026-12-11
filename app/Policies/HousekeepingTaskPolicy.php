<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\HousekeepingTask;
use App\Models\User;

class HousekeepingTaskPolicy extends HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAnyInCurrentHotel($user, [TeamPermission::ManageHousekeeping]);
    }

    public function view(User $user, HousekeepingTask $task): bool
    {
        return $this->canAny($user, $task, [TeamPermission::ManageHousekeeping]);
    }

    public function create(User $user): bool
    {
        return $this->canCreateInCurrentHotel($user, TeamPermission::ManageHousekeeping);
    }

    public function update(User $user, HousekeepingTask $task): bool
    {
        return $this->allowed($user, $task, TeamPermission::ManageHousekeeping);
    }

    public function delete(User $user, HousekeepingTask $task): bool
    {
        return $this->allowed($user, $task, TeamPermission::ManageSettings);
    }
}
