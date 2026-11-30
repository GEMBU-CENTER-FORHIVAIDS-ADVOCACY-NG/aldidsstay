<?php

namespace App\Support;

/**
 * Tenant-aware storage paths.
 *
 * Uploaded files live under hotels/{hotel-id}/ so one hotel can never read or
 * overwrite another hotel's files, even when the same relative path is used.
 */
class HotelStorage
{
    /**
     * Build a storage path for a hotel, defaulting to the active hotel.
     */
    public static function path(string $path, ?int $hotelId = null): string
    {
        $hotelId ??= hotelContext()->require()->id;

        return 'hotels/'.$hotelId.'/'.ltrim($path, '/');
    }

    /**
     * Public URL for a stored file. Already-prefixed paths are left intact.
     */
    public static function url(?string $path, ?int $hotelId = null): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'hotels/')) {
            return asset('storage/'.$path);
        }

        return asset('storage/'.self::path($path, $hotelId));
    }
}
