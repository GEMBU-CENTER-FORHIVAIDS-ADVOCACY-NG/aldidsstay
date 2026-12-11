<?php

namespace App\Enums;

enum TeamRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Waiter = 'waiter';
    case Cashier = 'cashier';
    case Kitchen = 'kitchen';
    case Housekeeping = 'housekeeping';

    /**
     * Get the display label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Receptionist => 'Receptionist',
            self::Waiter => 'Waiter',
            self::Cashier => 'Cashier',
            self::Kitchen => 'Kitchen',
            self::Housekeeping => 'Housekeeping',
        };
    }

    /**
     * Operations this role may perform in its hotel.
     *
     * @return array<TeamPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => TeamPermission::cases(),
            self::Manager => [
                TeamPermission::UpdateTeam,
                TeamPermission::AddMember,
                TeamPermission::UpdateMember,
                TeamPermission::RemoveMember,
                TeamPermission::CreateInvitation,
                TeamPermission::CancelInvitation,
                TeamPermission::ManageBookings,
                TeamPermission::ManageHousekeeping,
                TeamPermission::CheckInGuests,
                TeamPermission::ManageFolio,
                TeamPermission::TakeOrders,
                TeamPermission::PrepareOrders,
                TeamPermission::TakeHotelPayments,
                TeamPermission::TakeRestaurantPayments,
                TeamPermission::ManageShifts,
                TeamPermission::ViewReports,
                TeamPermission::ManageSettings,
                TeamPermission::ManageWallet,
                TeamPermission::ApproveRefunds,
                TeamPermission::ApproveDiscounts,
                TeamPermission::ApproveVoids,
                TeamPermission::ManageGateways,
            ],
            self::Receptionist => [
                TeamPermission::ManageBookings,
                TeamPermission::ManageHousekeeping,
                TeamPermission::CheckInGuests,
                TeamPermission::ManageFolio,
                TeamPermission::TakeHotelPayments,
                TeamPermission::ManageWallet,
                TeamPermission::ViewReports,
            ],
            self::Waiter, => [
                TeamPermission::TakeOrders,
            ],
            self::Cashier => [
                TeamPermission::TakeOrders,
                TeamPermission::TakeRestaurantPayments,
                TeamPermission::ManageWallet,
                TeamPermission::ManageShifts,
                TeamPermission::ViewReports,
            ],
            self::Kitchen => [
                TeamPermission::PrepareOrders,
            ],
            self::Housekeeping => [
                TeamPermission::ManageHousekeeping,
            ],
        };
    }

    /**
     * Determine if the role has the given permission.
     */
    public function hasPermission(TeamPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Hierarchy level. Higher numbers indicate higher privileges.
     */
    public function level(): int
    {
        return match ($this) {
            self::Owner => 6,
            self::Manager => 5,
            self::Receptionist => 4,
            self::Cashier => 3,
            self::Waiter => 2,
            self::Kitchen => 1,
            self::Housekeeping => 1,
        };
    }

    public function isAtLeast(TeamRole $role): bool
    {
        return $this->level() >= $role->level();
    }

    /**
     * Roles that can be assigned to members (never Owner).
     *
     * @return array<array{value: string, label: string}>
     */
    public static function assignable(): array
    {
        return collect(self::cases())
            ->filter(fn (self $role) => $role !== self::Owner)
            ->map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()])
            ->values()
            ->toArray();
    }
}
