<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::CheckedIn => 'Checked in',
            self::CheckedOut => 'Checked out',
            self::NoShow => 'No show',
            default => ucfirst($this->value),
        };
    }

    /** @return array<self> */
    public static function active(): array
    {
        return [self::Confirmed, self::CheckedIn];
    }

    public function isCancelled(): bool
    {
        return in_array($this, [self::Cancelled, self::NoShow], true);
    }
}
