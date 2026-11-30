<?php

namespace App\Enums;

enum WalletStatus: string
{
    case Active = 'active';
    case Frozen = 'frozen';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function canSpend(): bool
    {
        return $this === self::Active;
    }
}
