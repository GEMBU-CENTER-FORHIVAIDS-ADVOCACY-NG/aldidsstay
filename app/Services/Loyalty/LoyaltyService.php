<?php

namespace App\Services\Loyalty;

use App\Enums\LoyaltyTransactionType;
use App\Enums\WalletTransactionCategory;
use App\Models\Customer;
use App\Models\Guest;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Wallets\WalletService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only place loyalty balances change. Every movement is a ledger row,
 * idempotent by reference, with balance_before/after for reconciliation.
 */
class LoyaltyService
{
    public function __construct(
        private readonly LoyaltySettings $settings,
        private readonly WalletService $wallets,
    ) {}

    public function accountFor(Team $hotel, ?User $user = null, ?Guest $guest = null, ?Customer $customer = null): ?LoyaltyAccount
    {
        if ($user !== null) {
            return LoyaltyAccount::withoutHotelScope()->firstOrCreate([
                'team_id' => $hotel->id,
                'user_id' => $user->id,
            ], [
                'guest_id' => $guest?->id,
                'customer_id' => $customer?->id,
            ]);
        }

        if ($guest !== null) {
            if ($guest->user_id !== null && $guest->user !== null) {
                return $this->accountFor($hotel, $guest->user, $guest, $customer);
            }

            return LoyaltyAccount::withoutHotelScope()->firstOrCreate([
                'team_id' => $hotel->id,
                'guest_id' => $guest->id,
            ]);
        }

        if ($customer !== null) {
            if ($customer->user_id !== null && $customer->user !== null) {
                return $this->accountFor($hotel, $customer->user, null, $customer);
            }

            return LoyaltyAccount::withoutHotelScope()->firstOrCreate([
                'team_id' => $hotel->id,
                'customer_id' => $customer->id,
            ]);
        }

        return null;
    }

    public function earn(
        Team $hotel,
        ?User $user,
        ?Guest $guest,
        ?Customer $customer,
        int $amountMinor,
        string $reference,
        ?Model $source = null,
        ?User $actor = null,
        ?string $description = null,
    ): ?LoyaltyTransaction {
        if (! $this->settings->enabled($hotel)) {
            return null;
        }

        $points = $this->settings->pointsForSpend($hotel, $amountMinor);

        if ($points <= 0) {
            return null;
        }

        $account = $this->accountFor($hotel, $user, $guest, $customer);

        if ($account === null) {
            return null;
        }

        return $this->apply($account, LoyaltyTransactionType::Earn, $points, $reference, $source, $actor, $description ?? 'Points earned on spend.');
    }

    public function redeemToWallet(LoyaltyAccount $account, int $points, Wallet $wallet, string $reference, ?User $actor = null): LoyaltyTransaction
    {
        $hotel = $account->hotel;
        abort_if($hotel === null, 422, 'This loyalty account has no hotel.');
        abort_if($wallet->team_id !== $hotel->id, 422, 'The wallet belongs to a different hotel.');
        abort_if($points < $this->settings->minRedeemPoints($hotel), 422, 'Minimum redemption is '.$this->settings->minRedeemPoints($hotel).' points.');

        $valueMinor = $points * $this->settings->redeemValueMinor($hotel);
        abort_if($valueMinor <= 0, 422, 'Redemption value is not configured.');

        return DB::transaction(function () use ($account, $points, $wallet, $reference, $actor, $valueMinor): LoyaltyTransaction {
            $transaction = $this->apply(
                $account,
                LoyaltyTransactionType::Redeem,
                -$points,
                $reference,
                null,
                $actor,
                'Redeemed '.$points.' points to wallet.',
            );

            $this->wallets->credit(
                wallet: $wallet,
                amount: $valueMinor,
                category: WalletTransactionCategory::Bonus,
                reference: 'LOYALTY-REDEEM-'.$reference,
                description: 'Loyalty points redemption ('.$points.' points)',
                createdBy: $actor,
                meta: ['loyalty_reference' => $reference],
            );

            return $transaction;
        });
    }

    public function adjust(LoyaltyAccount $account, int $deltaPoints, string $reason, string $reference, ?User $actor = null): LoyaltyTransaction
    {
        abort_if($deltaPoints === 0, 422, 'Adjustment points cannot be zero.');

        return $this->apply($account, LoyaltyTransactionType::Adjust, $deltaPoints, $reference, null, $actor, $reason);
    }

    private function apply(LoyaltyAccount $account, LoyaltyTransactionType $type, int $deltaPoints, string $reference, ?Model $source, ?User $actor, ?string $description): LoyaltyTransaction
    {
        $existing = LoyaltyTransaction::withoutHotelScope()->where('reference', $reference)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($account, $type, $deltaPoints, $reference, $source, $actor, $description): LoyaltyTransaction {
                /** @var LoyaltyAccount $locked */
                $locked = LoyaltyAccount::withoutHotelScope()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                $before = (int) $locked->points_balance;
                $after = $before + $deltaPoints;

                abort_if($after < 0, 422, 'Insufficient loyalty points.');

                $locked->forceFill([
                    'points_balance' => $after,
                    'lifetime_points' => $type === LoyaltyTransactionType::Earn
                        ? (int) $locked->lifetime_points + $deltaPoints
                        : $locked->lifetime_points,
                ])->save();

                return LoyaltyTransaction::create([
                    'team_id' => $locked->team_id,
                    'loyalty_account_id' => $locked->id,
                    'type' => $type,
                    'points' => abs($deltaPoints),
                    'balance_before' => $before,
                    'balance_after' => $after,
                    'reference' => $reference,
                    'source_type' => $source?->getMorphClass(),
                    'source_id' => $source?->getKey(),
                    'description' => $description,
                    'created_by' => $actor?->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return LoyaltyTransaction::withoutHotelScope()->where('reference', $reference)->firstOrFail();
        }
    }
}
