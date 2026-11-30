<?php

namespace App\Support;

use App\Models\Team;
use RuntimeException;

/**
 * The single source of truth for the active hotel (a Team) for the current
 * request, job or command. Every tenant-scoped model reads its hotel id here.
 */
class HotelContext
{
    protected ?Team $hotel = null;

    protected bool $platformWide = false;

    /**
     * Set the active hotel from a model, id or slug.
     */
    public function set(Team|int|string|null $hotel): static
    {
        if ($hotel === null) {
            return $this->clear();
        }

        if ($hotel instanceof Team) {
            $this->hotel = $hotel;
            $this->platformWide = false;

            return $this;
        }

        $query = Team::query();

        $this->hotel = is_int($hotel)
            ? $query->find($hotel)
            : $query->where('slug', $hotel)->first();

        $this->platformWide = false;

        return $this;
    }

    /**
     * Get the active hotel, if any.
     */
    public function hotel(): ?Team
    {
        return $this->hotel;
    }

    /**
     * Get the active hotel or fail.
     */
    public function require(): Team
    {
        if ($this->hotel === null) {
            throw new RuntimeException('No hotel is active in the current context.');
        }

        return $this->hotel;
    }

    /**
     * Get the active hotel id, if any.
     */
    public function id(): ?int
    {
        return $this->hotel?->id;
    }

    public function hasHotel(): bool
    {
        return $this->hotel !== null;
    }

    /**
     * Temporarily remove the hotel scope for platform-level work.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function platformWide(callable $callback): mixed
    {
        $previous = $this->platformWide;

        $this->platformWide = true;

        try {
            return $callback();
        } finally {
            $this->platformWide = $previous;
        }
    }

    public function isPlatformWide(): bool
    {
        return $this->platformWide;
    }

    /**
     * Cache key namespaced to the active hotel.
     *
     * A missing hotel is a hard error: silently falling back to a global key
     * would risk serving one hotel's cached data to another.
     */
    public function cacheKey(string $key, ?Team $hotel = null): string
    {
        $hotel ??= $this->require();

        return 'hotel:'.$hotel->id.':'.ltrim($key, ':');
    }

    /**
     * Cache tag shared by every cache entry belonging to the active hotel.
     *
     * @return array<int, string>
     */
    public function cacheTags(?Team $hotel = null): array
    {
        $hotel ??= $this->require();

        return ['hotel:'.$hotel->id];
    }

    /**
     * Forget the active hotel.
     */
    public function clear(): static
    {
        $this->hotel = null;

        return $this;
    }
}
