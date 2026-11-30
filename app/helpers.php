<?php

use App\Models\Team;
use App\Support\HotelContext;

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
