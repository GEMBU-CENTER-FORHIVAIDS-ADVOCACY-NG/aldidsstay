<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Held = 'held';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Served, self::Delivered, self::Cancelled], true);
    }
}
