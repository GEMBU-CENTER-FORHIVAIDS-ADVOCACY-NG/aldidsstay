<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Team;
use Carbon\CarbonInterface;

/**
 * Computes booking totals entirely on the server. The client never sends
 * prices — it only sends dates and a room choice.
 */
class PriceCalculator
{
    /**
     * @return array{
     *     nights: int,
     *     nightly_rate: float,
     *     subtotal: float,
     *     discount: float,
     *     tax: float,
     *     service_charge: float,
     *     total: float,
     *     deposit: float
     * }
     */
    public function calculate(
        RoomType $roomType,
        CarbonInterface $checkIn,
        CarbonInterface $checkOut,
        ?Team $hotel = null,
        ?Offer $offer = null,
    ): array {
        $hotel ??= currentHotel();

        $nights = max(1, $checkIn->diffInDays($checkOut));

        $seasonal = RoomRateOverride::query()
            ->where('room_type_id', $roomType->id)
            ->when($hotel !== null, fn ($query) => $query->where('team_id', $hotel->id))
            ->whereDate('starts_on', '<=', $checkIn->toDateString())
            ->whereDate('ends_on', '>=', $checkOut->toDateString())
            ->orderBy('starts_on')
            ->first();

        $nightlyRate = $seasonal !== null ? (float) $seasonal->nightly_rate : (float) $roomType->base_price;
        $subtotal = round($nights * $nightlyRate, 2);
        $discount = $offer?->discountFor($subtotal) ?? 0.0;

        $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
        $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));
        $showTax = (bool) ($hotel?->show_tax ?? true);
        $showServiceCharge = (bool) ($hotel?->show_service_charge ?? true);

        $taxable = $subtotal - $discount;
        $tax = $showTax ? round($taxable * $taxPercent / 100, 2) : 0.0;
        $serviceCharge = $showServiceCharge ? round($taxable * $servicePercent / 100, 2) : 0.0;
        $total = round($taxable + $tax + $serviceCharge, 2);

        $depositPercent = (float) config('hotel.booking.deposit_percent', 30);

        return [
            'nights' => $nights,
            'nightly_rate' => $nightlyRate,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'service_charge' => $serviceCharge,
            'total' => $total,
            'deposit' => round($total * $depositPercent / 100, 2),
        ];
    }
}
