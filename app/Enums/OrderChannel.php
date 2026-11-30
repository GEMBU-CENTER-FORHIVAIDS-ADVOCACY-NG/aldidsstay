<?php

namespace App\Enums;

enum OrderChannel: string
{
    case Online = 'online';
    case Pos = 'pos';

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
