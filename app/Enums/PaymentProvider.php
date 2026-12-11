<?php

namespace App\Enums;

enum PaymentProvider: string
{
    case Paystack = 'paystack';
    case Flutterwave = 'flutterwave';
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Pos = 'pos';
    case Wallet = 'wallet';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BankTransfer => 'Bank transfer',
            self::Pos => 'POS card',
            default => ucfirst($this->value),
        };
    }

    public function isOnline(): bool
    {
        return in_array($this, [self::Paystack, self::Flutterwave], true);
    }
}
