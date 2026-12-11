<?php

namespace App\Enums;

enum TeamPermission: string
{
    case UpdateTeam = 'team:update';
    case DeleteTeam = 'team:delete';
    case AddMember = 'member:add';
    case UpdateMember = 'member:update';
    case RemoveMember = 'member:remove';
    case CreateInvitation = 'invitation:create';
    case CancelInvitation = 'invitation:cancel';

    case ManageBookings = 'booking:manage';
    case ManageHousekeeping = 'housekeeping:manage';
    case CheckInGuests = 'booking:checkin';
    case ManageFolio = 'folio:manage';
    case TakeOrders = 'order:take';
    case PrepareOrders = 'order:prepare';
    case TakeHotelPayments = 'hotel-payment:take';
    case TakeRestaurantPayments = 'restaurant-payment:take';
    case ManageShifts = 'shift:manage';
    case ViewReports = 'report:view';
    case ManageSettings = 'settings:update';
    case ManageWallet = 'wallet:manage';
    case ApproveRefunds = 'refund:approve';
    case ApproveDiscounts = 'discount:approve';
    case ApproveVoids = 'void:approve';
    case ManageGateways = 'gateway:manage';
    case TransferOwnership = 'team:transfer';

    public function label(): string
    {
        return match ($this) {
            self::UpdateTeam => 'Edit hotel profile',
            self::DeleteTeam => 'Delete / archive hotel',
            self::AddMember => 'Add staff members',
            self::UpdateMember => 'Change staff roles',
            self::RemoveMember => 'Remove staff members',
            self::CreateInvitation => 'Invite staff',
            self::CancelInvitation => 'Cancel invitations',
            self::ManageBookings => 'Manage bookings',
            self::ManageHousekeeping => 'Manage housekeeping',
            self::CheckInGuests => 'Check guests in/out',
            self::ManageFolio => 'Manage guest folios',
            self::TakeOrders => 'Take orders (POS)',
            self::PrepareOrders => 'Prepare orders (kitchen)',
            self::TakeHotelPayments => 'Take hotel payments (bookings & folio)',
            self::TakeRestaurantPayments => 'Take restaurant payments (POS & orders)',
            self::ManageShifts => 'Open/close POS shifts',
            self::ViewReports => 'View reports',
            self::ManageSettings => 'Manage hotel settings',
            self::ManageWallet => 'Manage guest wallets',
            self::ApproveRefunds => 'Approve refunds',
            self::ApproveDiscounts => 'Approve discounts & rate overrides',
            self::ApproveVoids => 'Approve voids',
            self::ManageGateways => 'Manage payment gateways',
            self::TransferOwnership => 'Transfer hotel ownership',
        };
    }
}
