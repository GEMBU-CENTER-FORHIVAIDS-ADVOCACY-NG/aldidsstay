<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Single source of truth for room availability.
 *
 * A room is unavailable when an active booking overlaps the requested dates.
 * Pending bookings block rooms too, so two guests cannot hold the same room
 * while one of them is still paying.
 */
class AvailabilityService
{
    /** @return array<int> */
    private function blockingStatuses(): array
    {
        return array_map(
            fn (string $status) => BookingStatus::from($status),
            config('hotel.booking.blocking_statuses', ['pending', 'confirmed', 'checked_in']),
        );
    }

    /**
     * Apply the overlapping-booking constraint to a room query.
     */
    public function scopeAvailable(Builder $query, CarbonInterface $checkIn, CarbonInterface $checkOut): Builder
    {
        return $query
            ->where('status', 'available')
            ->whereDoesntHave('bookings', function (Builder $booking) use ($checkIn, $checkOut): void {
                $booking
                    ->whereIn('status', $this->blockingStatuses())
                    ->whereDate('check_in', '<', $checkOut->toDateString())
                    ->whereDate('check_out', '>', $checkIn->toDateString());
            });
    }

    /**
     * Available physical rooms for the given room type and dates.
     *
     * @return Collection<int, Room>
     */
    public function roomsFor(RoomType $roomType, CarbonInterface $checkIn, CarbonInterface $checkOut): Collection
    {
        return $this->scopeAvailable(
            Room::query()->where('room_type_id', $roomType->id),
            $checkIn,
            $checkOut,
        )->orderBy('number')->get();
    }

    /**
     * Check one specific room, with an optional exclusion (used by the
     * front desk when editing a booking).
     */
    public function isRoomAvailable(
        Room $room,
        CarbonInterface $checkIn,
        CarbonInterface $checkOut,
        ?int $excludeBookingId = null,
    ): bool {
        if (! $room->isAvailable()) {
            return false;
        }

        return ! $room->bookings()
            ->whereIn('status', $this->blockingStatuses())
            ->when($excludeBookingId, fn (Builder $q) => $q->whereKeyNot($excludeBookingId))
            ->whereDate('check_in', '<', $checkOut->toDateString())
            ->whereDate('check_out', '>', $checkIn->toDateString())
            ->exists();
    }

    /**
     * Room types that have at least one free room for the dates and capacity.
     *
     * @return Collection<int, RoomType>
     */
    public function roomTypes(
        CarbonInterface $checkIn,
        CarbonInterface $checkOut,
        ?int $capacity = null,
        ?int $roomTypeId = null,
    ): Collection {
        return RoomType::query()
            ->where('is_active', true)
            ->when($capacity, fn (Builder $q) => $q->where('capacity', '>=', $capacity))
            ->when($roomTypeId, fn (Builder $q) => $q->whereKey($roomTypeId))
            ->whereHas('rooms', function (Builder $query) use ($checkIn, $checkOut): void {
                $this->scopeAvailable($query, $checkIn, $checkOut);
            })
            ->with('images')
            ->orderBy('base_price')
            ->get();
    }
}
