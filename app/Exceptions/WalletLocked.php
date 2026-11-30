<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;

class WalletLocked extends WalletException
{
    public function __construct(public readonly CarbonInterface $lockedUntil)
    {
        parent::__construct('Too many incorrect PIN attempts. Please try again later.');
    }
}
