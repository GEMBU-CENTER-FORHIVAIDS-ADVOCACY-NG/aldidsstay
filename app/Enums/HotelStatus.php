<?php

namespace App\Enums;

enum HotelStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function isPublic(): bool
    {
        return $this === self::Active;
    }
}
