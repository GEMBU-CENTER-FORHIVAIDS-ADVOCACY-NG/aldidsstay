<?php

use App\Models\Team;
use App\Support\HotelContext;
use App\Support\HotelStorage;

if (! function_exists('hotelContext')) {
    /**
     * Get the service holding the active hotel.
     */
    function hotelContext(): HotelContext
    {
        return app(HotelContext::class);
    }
}

if (! function_exists('currentHotel')) {
    /**
     * Get the active hotel, if any.
     */
    function currentHotel(): ?Team
    {
        return hotelContext()->hotel();
    }
}

if (! function_exists('currentHotelId')) {
    function currentHotelId(): ?int
    {
        return hotelContext()->id();
    }
}

if (! function_exists('hotelCacheKey')) {
    /**
     * Get a cache key scoped to the active hotel.
     */
    function hotelCacheKey(string $key): string
    {
        return hotelContext()->cacheKey($key);
    }
}

if (! function_exists('hotelCacheTags')) {
    /**
     * Get the cache tag shared by the active hotel's entries.
     *
     * @return array<int, string>
     */
    function hotelCacheTags(): array
    {
        return hotelContext()->cacheTags();
    }
}

if (! function_exists('hotelStoragePath')) {
    /**
     * Get a storage path scoped to a hotel.
     */
    function hotelStoragePath(string $path = '', ?int $hotelId = null): string
    {
        return HotelStorage::path($path, $hotelId);
    }
}

if (! function_exists('hotelStorageUrl')) {
    /**
     * Get the public URL of a hotel-scoped stored file.
     */
    function hotelStorageUrl(?string $path, ?int $hotelId = null): ?string
    {
        return HotelStorage::url($path, $hotelId);
    }
}

if (! function_exists('hotelScope')) {
    /**
     * Run a callback without the hotel scope (platform-level operations only).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    function hotelScope(callable $callback): mixed
    {
        return hotelContext()->platformWide($callback);
    }
}
