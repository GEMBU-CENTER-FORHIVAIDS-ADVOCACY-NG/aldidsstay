<?php

namespace App\Exceptions;

class LimitExceeded extends WalletException
{
    public static function for(string $label, float $limit): self
    {
        return new self(sprintf(
            'This transaction exceeds the %s limit of %s.',
            $label,
            number_format($limit, 2),
        ));
    }
}
