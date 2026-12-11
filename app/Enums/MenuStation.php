<?php

namespace App\Enums;

enum MenuStation: string
{
    case Kitchen = 'kitchen';
    case Bar = 'bar';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
