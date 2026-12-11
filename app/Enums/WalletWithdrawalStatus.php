<?php

namespace App\Enums;

enum WalletWithdrawalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
