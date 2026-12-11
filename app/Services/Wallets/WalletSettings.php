<?php

namespace App\Services\Wallets;

use App\Models\Setting;
use App\Models\Team;
use App\Support\Money;

/**
 * Hotel-specific wallet rules. Values are read directly from the hotel's
 * settings so jobs and webhooks do not need an active request context.
 */
class WalletSettings
{
    public function enabled(Team $hotel): bool
    {
        return (bool) $this->value($hotel, 'wallet.enabled', true);
    }

    public function minTopup(Team $hotel): int
    {
        return Money::minor((string) $this->value(
            $hotel,
            'wallet.min_topup',
            config('hotel.min_topup_amount', 1000),
        ));
    }

    public function maxTopup(Team $hotel): int
    {
        return Money::minor((string) $this->value(
            $hotel,
            'wallet.max_topup',
            config('hotel.max_topup_amount', 1000000),
        ));
    }

    public function maxBalance(Team $hotel): int
    {
        return Money::minor((string) $this->value(
            $hotel,
            'wallet.max_balance',
            config('hotel.max_wallet_balance', 5000000),
        ));
    }

    public function dailySpendLimit(Team $hotel): ?int
    {
        $value = $this->value($hotel, 'wallet.daily_spend_limit', config('hotel.daily_spend_limit'));

        if ($value === null || $value === '') {
            return null;
        }

        $minor = Money::minor((string) $value);

        return $minor > 0 ? $minor : null;
    }

    public function perTransactionLimit(Team $hotel): ?int
    {
        $value = $this->value($hotel, 'wallet.per_transaction_limit', config('hotel.wallet.per_transaction_limit'));

        if ($value === null || $value === '') {
            return null;
        }

        $minor = Money::minor((string) $value);

        return $minor > 0 ? $minor : null;
    }

    public function transfersEnabled(Team $hotel): bool
    {
        return (bool) $this->value($hotel, 'wallet.transfers_enabled', false);
    }

    public function withdrawalsEnabled(Team $hotel): bool
    {
        return (bool) $this->value($hotel, 'wallet.withdrawals_enabled', false);
    }

    /** Adjustments at/above this amount (kobo) need a second approver. Null = approve immediately. */
    public function adjustmentApprovalThreshold(Team $hotel): ?int
    {
        $value = $this->value($hotel, 'wallet.adjustment_approval_threshold', null);

        if ($value === null || $value === '') {
            return null;
        }

        $minor = Money::minor((string) $value);

        return $minor > 0 ? $minor : null;
    }

    public function suspiciousHourlyLimit(Team $hotel): int
    {
        return max(1, (int) $this->value($hotel, 'wallet.suspicious_hourly_limit', 20));
    }

    public function lowBalanceThreshold(Team $hotel): ?int
    {
        $value = $this->value($hotel, 'wallet.low_balance_threshold', config('hotel.wallet.low_balance_threshold'));

        if ($value === null || $value === '') {
            return null;
        }

        $minor = Money::minor((string) $value);

        return $minor > 0 ? $minor : null;
    }

    public function refundToWalletByDefault(Team $hotel): bool
    {
        return (bool) $this->value($hotel, 'wallet.refund_to_wallet_default', true);
    }

    /**
     * Bonus for a completed top-up. Rules are stored as
     * [['min' => 50000, 'bonus' => 2000], ...] and the best matching rule wins.
     */
    public function bonusFor(Team $hotel, int $amountMinor): int
    {
        $rules = $this->value($hotel, 'wallet.bonus_rules', []);

        if (! is_array($rules)) {
            return 0;
        }

        $best = 0;

        foreach ($rules as $rule) {
            if (! is_array($rule) || ! isset($rule['min'])) {
                continue;
            }

            $minimum = Money::minor((string) $rule['min']);

            if ($amountMinor < $minimum) {
                continue;
            }

            $bonus = isset($rule['percent'])
                ? (int) round($amountMinor * ((float) $rule['percent'] / 100))
                : Money::minor((string) ($rule['bonus'] ?? 0));

            $best = max($best, $bonus);
        }

        return max(0, min($best, $this->maxBalance($hotel)));
    }

    /** @return array<string, mixed> */
    public function presentation(Team $hotel): array
    {
        $dailySpendLimit = $this->dailySpendLimit($hotel);
        $perTransactionLimit = $this->perTransactionLimit($hotel);

        return [
            'enabled' => $this->enabled($hotel),
            'minTopup' => Money::major($this->minTopup($hotel)),
            'maxTopup' => Money::major($this->maxTopup($hotel)),
            'maxBalance' => Money::major($this->maxBalance($hotel)),
            'dailySpendLimit' => $dailySpendLimit === null ? null : Money::major($dailySpendLimit),
            'perTransactionLimit' => $perTransactionLimit === null ? null : Money::major($perTransactionLimit),
            'lowBalanceThreshold' => ($threshold = $this->lowBalanceThreshold($hotel)) === null ? null : Money::major($threshold),
            'transfersEnabled' => $this->transfersEnabled($hotel),
            'withdrawalsEnabled' => $this->withdrawalsEnabled($hotel),
            'adjustmentApprovalThreshold' => ($adjThreshold = $this->adjustmentApprovalThreshold($hotel)) === null ? null : Money::major($adjThreshold),
            'refundToWalletDefault' => $this->refundToWalletByDefault($hotel),
            'bonusRules' => $this->value($hotel, 'wallet.bonus_rules', []),
        ];
    }

    /** @return array<int, array{min: float, bonus: float, percent: float|null}> */
    public function normalizeBonusRules(mixed $rules): array
    {
        if (! is_array($rules)) {
            return [];
        }

        $normalized = [];

        foreach ($rules as $rule) {
            if (! is_array($rule) || ! filled($rule['min'] ?? null)) {
                continue;
            }

            $minimum = Money::major(Money::minor((string) $rule['min']));
            $bonus = filled($rule['bonus'] ?? null)
                ? Money::major(Money::minor((string) $rule['bonus']))
                : 0.0;
            $percent = filled($rule['percent'] ?? null)
                ? min(100, max(0, (float) $rule['percent']))
                : null;

            if ($minimum <= 0 || ($bonus <= 0 && $percent === null)) {
                continue;
            }

            $normalized[] = [
                'min' => $minimum,
                'bonus' => $bonus,
                'percent' => $percent,
            ];
        }

        usort($normalized, fn (array $a, array $b) => $b['min'] <=> $a['min']);

        return $normalized;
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
