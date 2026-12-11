<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Exceptions\RoomUnavailableException;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Offer;
use App\Models\Room;
use App\Models\Team;
use App\Models\User;
use App\Services\Wallets\WalletService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        ?string $promoCode = null,
        ?float $rateOverride = null,
    ): Booking {
        return DB::transaction(function () use (
            $hotel, $room, $checkIn, $checkOut, $guest, $adults, $children,
            $notes, $user, $createdBy, $source, $status, $promoCode, $rateOverride,
        ): Booking {
            // Lock the room row so concurrent bookings serialise here.
            $lockedRoom = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $this->availability->isRoomAvailable($lockedRoom, $checkIn, $checkOut)) {
                throw new RoomUnavailableException;
            }

            $offer = $rateOverride === null ? $this->resolveOffer($hotel, $promoCode) : null;
            $pricing = $this->prices->calculate($lockedRoom->roomType, $checkIn, $checkOut, $hotel, $offer);

            if ($rateOverride !== null) {
                // Manager-approved override replaces the room subtotal; tax
                // and service charge are still derived from it server-side.
                $pricing['subtotal'] = round($rateOverride, 2);
                $pricing['discount'] = 0.0;
                $pricing['tax'] = ($hotel->show_tax ?? true)
                    ? round($rateOverride * ((float) $hotel->tax_percent / 100), 2)
                    : 0.0;
                $pricing['service_charge'] = ($hotel->show_service_charge ?? true)
                    ? round($rateOverride * ((float) $hotel->service_charge_percent / 100), 2)
                    : 0.0;
                $pricing['total'] = round($rateOverride + $pricing['tax'] + $pricing['service_charge'], 2);
            }
            $guestModel = $this->resolveGuest($hotel, $guest, $user);

            $booking = Booking::create([
                'team_id' => $hotel->id,
                'reference' => $this->generateReference(),
                'guest_id' => $guestModel?->id,
                'user_id' => $user?->id,
                'room_id' => $lockedRoom->id,
                'offer_id' => $offer?->id,
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'adults' => $adults,
                'children' => $children,
                'subtotal' => $pricing['subtotal'],
                'discount' => $pricing['discount'],
                'promo_code' => $offer?->code,
                'tax' => $pricing['tax'],
                'service_charge' => $pricing['service_charge'],
                'total' => $pricing['total'],
                'status' => $status,
                'source' => $source,
                'notes' => $notes,
                'created_by' => $createdBy?->id,
            ]);

            if ($offer !== null && $pricing['discount'] > 0) {
                $offer->increment('used_count');
            }

            return $booking;
        });
    }

    private function resolveOffer(Team $hotel, ?string $promoCode): ?Offer
    {
        $promoCode = is_string($promoCode) ? trim($promoCode) : '';

        if ($promoCode === '') {
            return null;
        }

        $offer = Offer::query()
            ->where('team_id', $hotel->id)
            ->whereRaw('LOWER(code) = ?', [strtolower($promoCode)])
            ->lockForUpdate()
            ->first();

        if ($offer === null || ! $offer->isActiveNow()) {
            throw ValidationException::withMessages([
                'promo_code' => 'The promo code is invalid or no longer active.',
            ]);
        }

        return $offer;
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

        $model = Guest::create([
            'team_id' => $hotel->id,
            'user_id' => $user?->id,
            'full_name' => $guest['full_name'] ?? $user?->name ?? 'Guest',
            'phone' => $phone,
            'email' => $email,
            'address' => $guest['address'] ?? null,
            'nationality' => $guest['nationality'] ?? null,
            'notes' => $guest['notes'] ?? null,
        ]);

        app(WalletService::class)->walletForGuest($hotel, $model);

        return $model;
    }
}
