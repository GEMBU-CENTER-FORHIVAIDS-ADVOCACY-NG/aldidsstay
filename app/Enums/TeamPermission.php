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
    case CheckInGuests = 'booking:checkin';
    case ManageFolio = 'folio:manage';
    case TakeOrders = 'order:take';
    case PrepareOrders = 'order:prepare';
    case TakePayments = 'payment:take';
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
        return ucfirst(str_replace([':', '-', '_'], ' ', $this->value));
    }
}
