<?php

namespace App\Enums;

enum RefundDestination: string
{
    case Original = 'original';
    case Wallet = 'wallet';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
