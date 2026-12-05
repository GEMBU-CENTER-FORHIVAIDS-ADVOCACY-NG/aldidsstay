<?php

namespace App\Services;

use App\Models\Offer;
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
        $nightlyRate = (float) $roomType->base_price;
        $subtotal = round($nights * $nightlyRate, 2);
        $discount = $offer?->discountFor($subtotal) ?? 0.0;

        $taxPercent = (float) ($hotel?->tax_percent ?? config('hotel.tax_percent', 0));
        $servicePercent = (float) ($hotel?->service_charge_percent ?? config('hotel.service_charge_percent', 0));

        $taxable = $subtotal - $discount;
        $tax = round($taxable * $taxPercent / 100, 2);
        $serviceCharge = round($taxable * $servicePercent / 100, 2);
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
