<?php

namespace App\Exceptions;

class WalletFrozen extends WalletException
{
    public function __construct(?string $reason = null)
    {
        parent::__construct($reason !== null && $reason !== ''
            ? 'This wallet is frozen: '.$reason
            : 'This wallet is frozen.');
    }
}
