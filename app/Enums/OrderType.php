<?php

namespace App\Enums;

enum OrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';
    case RoomService = 'room_service';

    public function label(): string
    {
        return match ($this) {
            self::DineIn => 'Dine-in',
            self::RoomService => 'Room service',
            default => ucfirst($this->value),
        };
    }
}
