<?php

namespace App\Enums;

enum WalletTransactionCategory: string
{
    case Topup = 'topup';
    case Payment = 'payment';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
    case Transfer = 'transfer';
    case Bonus = 'bonus';
    case Reversal = 'reversal';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
