<?php

namespace App\Services\Loyalty;

use App\Models\Setting;
use App\Models\Team;
use App\Support\Money;

/**
 * Per-hotel loyalty rules stored in the hotel settings table.
 */
class LoyaltySettings
{
    public function enabled(Team $hotel): bool
    {
        return (bool) $this->value($hotel, 'loyalty.enabled', true);
    }

    /** Points earned per ₦100 spent. */
    public function earnPointsPer100(Team $hotel): int
    {
        return max(0, (int) $this->value($hotel, 'loyalty.earn_points_per_100', 1));
    }

    /** Wallet value (kobo) granted per point redeemed. Default ₦1 per point. */
    public function redeemValueMinor(Team $hotel): int
    {
        return Money::minor((string) $this->value($hotel, 'loyalty.redeem_value', '1.00'));
    }

    public function minRedeemPoints(Team $hotel): int
    {
        return max(1, (int) $this->value($hotel, 'loyalty.min_redeem_points', 100));
    }

    /** Points a spend in kobo earns under this hotel's rules. */
    public function pointsForSpend(Team $hotel, int $amountMinor): int
    {
        $rate = $this->earnPointsPer100($hotel);

        if ($rate <= 0 || $amountMinor <= 0) {
            return 0;
        }

        // ₦100 = 10,000 kobo.
        return intdiv($amountMinor, 10_000) * $rate;
    }

    /** @return array<string, mixed> */
    public function presentation(Team $hotel): array
    {
        return [
            'enabled' => $this->enabled($hotel),
            'earnPointsPer100' => $this->earnPointsPer100($hotel),
            'redeemValue' => Money::major($this->redeemValueMinor($hotel)),
            'minRedeemPoints' => $this->minRedeemPoints($hotel),
        ];
    }

    private function value(Team $hotel, string $key, mixed $default): mixed
    {
        $setting = Setting::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('key', $key)
            ->first();

        return $setting?->value ?? $default;
    }
}
