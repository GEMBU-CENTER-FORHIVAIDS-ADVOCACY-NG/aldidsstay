<?php

namespace App\Enums;

enum RoomStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Cleaning = 'cleaning';
    case Maintenance = 'maintenance';
    case Blocked = 'blocked';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function bookable(): bool
    {
        return $this === self::Available;
    }
}
