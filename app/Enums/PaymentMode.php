<?php

namespace App\Enums;

enum PaymentMode: string
{
    case Test = 'test';
    case Live = 'live';
}
