<?php

namespace App\Services\Reservations;

use App\Enums\ReservationStatus;
use App\Models\RestaurantTable;
use App\Models\Setting;
use App\Models\TableReservation;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for table-reservation availability, shared by the
 * public booking form and the admin reservations screens.
 */
class ReservationService
{
    /** Minutes a table stays reserved around each booking (turnover buffer). */
    public const TURNOVER_MINUTES = 120;

    /**
     * @return array<int, string> Blocked dates (Y-m-d) set by staff.
     */
    public function blockedDates(): array
    {
        $dates = Setting::get('restaurant.blocked_dates', []);

        return is_array($dates) ? array_values(array_filter($dates, 'is_string')) : [];
    }

    /**
     * @return array<int, array{date: string, time: string}> Blocked time slots.
     */
    public function blockedSlots(): array
    {
        $slots = Setting::get('restaurant.blocked_slots', []);

        if (! is_array($slots)) {
            return [];
        }

        return array_values(array_filter($slots, fn ($slot) => is_array($slot) && isset($slot['date'], $slot['time'])));
    }

    public function isBlocked(Carbon $when): bool
    {
        $date = $when->toDateString();

        if (in_array($date, $this->blockedDates(), true)) {
            return true;
        }

        $time = $when->format('H:i');

        foreach ($this->blockedSlots() as $slot) {
            if ($slot['date'] === $date && $slot['time'] === $time) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws ValidationException
     */
    public function assertAvailable(RestaurantTable $table, Carbon $start, int $partySize, ?int $ignoreReservationId = null): void
    {
        abort_unless($table->is_active, 422, 'That table is not available.');

        if ($partySize < 1 || $partySize > $table->capacity) {
            throw ValidationException::withMessages([
                'party_size' => 'The party is larger than the table capacity ('.$table->capacity.').',
            ]);
        }

        if ($this->isBlocked($start)) {
            throw ValidationException::withMessages([
                'reservation_date' => 'The restaurant is closed at that time. Please choose another date or time.',
            ]);
        }

        $conflict = TableReservation::query()
            ->where('restaurant_table_id', $table->id)
            ->whereDate('reservation_date', $start->toDateString())
            ->whereNotIn('status', [ReservationStatus::Cancelled, ReservationStatus::Completed])
            ->when($ignoreReservationId !== null, fn ($query) => $query->whereKeyNot($ignoreReservationId))
            ->get()
            ->contains(function (TableReservation $reservation) use ($start): bool {
                $existing = Carbon::parse($reservation->reservation_date->toDateString().' '.$reservation->reservation_time);

                return abs($existing->diffInMinutes($start)) < self::TURNOVER_MINUTES;
            });

        if ($conflict) {
            throw ValidationException::withMessages([
                'reservation_time' => 'That table is already reserved near this time.',
            ]);
        }
    }
}
