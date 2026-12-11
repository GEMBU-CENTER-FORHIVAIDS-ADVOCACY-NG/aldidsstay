<?php

namespace App\Enums;

enum LoyaltyTransactionType: string
{
    case Earn = 'earn';
    case Redeem = 'redeem';
    case Adjust = 'adjust';
    case Reversal = 'reversal';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
