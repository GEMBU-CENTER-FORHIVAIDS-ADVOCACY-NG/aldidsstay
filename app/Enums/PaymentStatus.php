<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Successful = 'successful';
    case Failed = 'failed';
    case Abandoned = 'abandoned';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public function label(): string
    {
        return match ($this) {
            self::PartiallyRefunded => 'Partially refunded',
            default => ucfirst($this->value),
        };
    }

    public function isSuccessful(): bool
    {
        return in_array($this, [self::Successful, self::PartiallyRefunded], true);
    }
}
