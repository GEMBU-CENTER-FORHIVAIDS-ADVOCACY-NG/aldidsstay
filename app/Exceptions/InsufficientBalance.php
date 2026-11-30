<?php

namespace App\Exceptions;

class InsufficientBalance extends WalletException
{
    public static function forWallet(float $available, float $requested): self
    {
        return new self(sprintf(
            'Insufficient wallet balance. Available: %s; requested: %s.',
            number_format($available, 2),
            number_format($requested, 2),
        ));
    }
}
