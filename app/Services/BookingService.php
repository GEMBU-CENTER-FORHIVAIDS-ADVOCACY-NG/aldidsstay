<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Exceptions\RoomUnavailableException;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates bookings with server-side pricing and row locking so two requests
 * can never reserve the same room for overlapping dates.
 */
class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PriceCalculator $prices,
    ) {}

    public function generateReference(): string
    {
        do {
            $reference = 'HTL-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Booking::withoutHotelScope()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * @param  array<string, mixed>  $guest
     *
     * @throws RoomUnavailableException
     */
    public function create(
        Team $hotel,
        Room $room,
        CarbonInterface $checkIn,
        CarbonInterface $checkOut,
        array $guest,
        int $adults = 1,
        int $children = 0,
        ?string $notes = null,
        ?User $user = null,
        ?User $createdBy = null,
        BookingSource $source = BookingSource::Online,
        BookingStatus $status = BookingStatus::Pending,
    ): Booking {
        return DB::transaction(function () use (
            $hotel, $room, $checkIn, $checkOut, $guest, $adults, $children,
            $notes, $user, $createdBy, $source, $status,
        ): Booking {
            // Lock the room row so concurrent bookings serialise here.
            $lockedRoom = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $this->availability->isRoomAvailable($lockedRoom, $checkIn, $checkOut)) {
                throw new RoomUnavailableException;
            }

            $pricing = $this->prices->calculate($lockedRoom->roomType, $checkIn, $checkOut, $hotel);
            $guestModel = $this->resolveGuest($hotel, $guest, $user);

            return Booking::create([
                'team_id' => $hotel->id,
                'reference' => $this->generateReference(),
                'guest_id' => $guestModel?->id,
                'user_id' => $user?->id,
                'room_id' => $lockedRoom->id,
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'adults' => $adults,
                'children' => $children,
                'subtotal' => $pricing['subtotal'],
                'discount' => $pricing['discount'],
                'tax' => $pricing['tax'],
                'service_charge' => $pricing['service_charge'],
                'total' => $pricing['total'],
                'status' => $status,
                'source' => $source,
                'notes' => $notes,
                'created_by' => $createdBy?->id,
            ]);
        });
    }

    /**
     * Find an existing guest by email/phone in this hotel, or create one.
     *
     * @param  array<string, mixed>  $guest
     */
    private function resolveGuest(Team $hotel, array $guest, ?User $user): ?Guest
    {
        $email = $guest['email'] ?? null;
        $phone = $guest['phone'] ?? null;

        if ($email === null && $phone === null && $user === null) {
            return null;
        }

        $query = Guest::query();

        if ($email) {
            $query->where('email', $email);
        } elseif ($phone) {
            $query->where('phone', $phone);
        } elseif ($user) {
            $query->where('user_id', $user->id);
        }

        $existing = $query->first();

        if ($existing) {
            $existing->update(array_filter([
                'user_id' => $user?->id ?? $existing->user_id,
                'full_name' => $guest['full_name'] ?? null,
                'phone' => $phone ?? null,
            ], fn ($value) => $value !== null));

            return $existing;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'user_id' => $user?->id,
            'full_name' => $guest['full_name'] ?? $user?->name ?? 'Guest',
            'phone' => $phone,
            'email' => $email,
            'address' => $guest['address'] ?? null,
            'nationality' => $guest['nationality'] ?? null,
            'notes' => $guest['notes'] ?? null,
        ]);
    }
}
