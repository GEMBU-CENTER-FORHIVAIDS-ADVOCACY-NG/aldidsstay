<?php

namespace App\Services\Wallets;

use App\Enums\TeamRole;
use App\Enums\WalletAdjustmentStatus;
use App\Enums\WalletStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Exceptions\LimitExceeded;
use App\Exceptions\WalletException;
use App\Exceptions\WalletFrozen;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Guest;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletAdjustment;
use App\Models\WalletTransaction;
use App\Notifications\SuspiciousWalletActivity;
use App\Notifications\WalletAdjusted;
use App\Notifications\WalletDebited;
use App\Notifications\WalletFrozen as WalletFrozenNotification;
use App\Notifications\WalletLowBalance;
use App\Notifications\WalletToppedUp;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * The only place wallet balances and ledger rows may change. Every mutation is
 * atomic, locked and idempotent by reference.
 */
class WalletService
{
    public function __construct(private readonly WalletSettings $settings) {}

    public function walletForUser(Team $hotel, User $user): Wallet
    {
        $wallet = $this->getOrCreateUserWallet($hotel, $user);

        $this->mergeGuestWalletsForUser($hotel, $user, $wallet);

        return $wallet->refresh();
    }

    public function walletForGuest(Team $hotel, Guest $guest): Wallet
    {
        if ($guest->user_id !== null && $guest->user !== null) {
            return $this->walletForUser($hotel, $guest->user);
        }

        $email = $guest->email !== null && $guest->email !== ''
            ? User::withoutGlobalScopes()->where('email', $guest->email)->whereNotNull('email_verified_at')->first()
            : null;

        if ($email !== null) {
            $guest->forceFill(['user_id' => $email->id])->save();

            return $this->walletForUser($hotel, $email);
        }

        return Wallet::withoutHotelScope()->firstOrCreate([
            'team_id' => $hotel->id,
            'guest_id' => $guest->id,
        ], [
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'balance' => '0.00',
            'status' => WalletStatus::Active,
        ]);
    }

    public function walletForCustomer(Team $hotel, Customer $customer): Wallet
    {
        if ($customer->user_id !== null && $customer->user !== null) {
            return $this->walletForUser($hotel, $customer->user);
        }

        $email = $customer->email !== null && $customer->email !== ''
            ? User::withoutGlobalScopes()->where('email', $customer->email)->whereNotNull('email_verified_at')->first()
            : null;

        if ($email !== null) {
            $customer->forceFill(['user_id' => $email->id])->save();

            return $this->walletForUser($hotel, $email);
        }

        return Wallet::withoutHotelScope()->firstOrCreate([
            'team_id' => $hotel->id,
            'customer_id' => $customer->id,
        ], [
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'balance' => '0.00',
            'status' => WalletStatus::Active,
        ]);
    }

    public function findForOwner(Team $hotel, ?User $user, ?Guest $guest = null): ?Wallet
    {
        if ($user !== null) {
            return Wallet::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->where('user_id', $user->id)
                ->first();
        }

        if ($guest === null) {
            return null;
        }

        if ($guest->user_id !== null) {
            return $this->findForOwner($hotel, $guest->user, null);
        }

        return Wallet::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('guest_id', $guest->id)
            ->first();
    }

    /**
     * Attach walk-in wallets to a user who has just verified the same email.
     *
     * @return int Number of guest wallets merged.
     */
    public function mergeGuestWalletsForUser(Team $hotel, User $user, ?Wallet $destination = null): int
    {
        if ($user->email_verified_at === null) {
            return 0;
        }

        $destination ??= $this->getOrCreateUserWallet($hotel, $user);
        $guests = Guest::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->get();

        $merged = 0;

        foreach ($guests as $guest) {
            $guestWallet = Wallet::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->where('guest_id', $guest->id)
                ->first();

            if ($guestWallet === null
                || $guestWallet->id === $destination->id
                || $guestWallet->status === WalletStatus::Closed) {
                continue;
            }

            if (Money::minor((string) $guestWallet->balance) > 0) {
                $this->transfer(
                    from: $guestWallet,
                    to: $destination,
                    amount: Money::major(Money::minor((string) $guestWallet->balance)),
                    reference: 'WALLET-MERGE-'.$guestWallet->id,
                    description: 'Merged guest wallet into '.$user->name.'’s wallet.',
                );
            }

            $guestWallet->forceFill(['status' => WalletStatus::Closed])->save();

            if ($guest->user_id === null) {
                $guest->forceFill(['user_id' => $user->id])->save();
            }

            $merged++;
        }

        return $merged;
    }

    public function credit(
        Wallet $wallet,
        int|float|string $amount,
        WalletTransactionCategory $category,
        string $reference,
        ?Model $source = null,
        ?string $description = null,
        ?User $createdBy = null,
        array $meta = [],
    ): WalletTransaction {
        $minor = Money::minor($amount);

        $this->assertPositive($minor);

        if ($wallet->status === WalletStatus::Closed) {
            throw new WalletException('This wallet is closed.');
        }

        $hotel = $wallet->hotel;

        if ($hotel === null) {
            throw new WalletException('This wallet has no hotel.');
        }

        if (in_array($category, [
            WalletTransactionCategory::Topup,
            WalletTransactionCategory::Bonus,
            WalletTransactionCategory::Adjustment,
        ], true)
            && Money::minor((string) $wallet->balance) + $minor > $this->settings->maxBalance($hotel)) {
            throw LimitExceeded::for('maximum wallet balance', Money::major($this->settings->maxBalance($hotel)));
        }

        $transaction = $this->runIdempotent($reference, $wallet, function () use (
            $wallet,
            $minor,
            $category,
            $reference,
            $source,
            $description,
            $createdBy,
            $meta,
        ): WalletTransaction {
            $locked = $this->lockWallet($wallet);
            $before = Money::minor((string) $locked->balance);
            $after = $before + $minor;

            $locked->forceFill(['balance' => Money::format($after)])->save();

            return WalletTransaction::create([
                'team_id' => $locked->team_id,
                'wallet_id' => $locked->id,
                'type' => WalletTransactionType::Credit,
                'category' => $category,
                'amount' => Money::format($minor),
                'balance_before' => Money::format($before),
                'balance_after' => Money::format($after),
                'reference' => $reference,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'description' => $description ?? $category->label().' to wallet',
                'meta' => $meta !== [] ? $meta : null,
                'created_by' => $createdBy?->id,
                'created_at' => now(),
            ]);
        });

        $this->notifyMovement($transaction, $category);

        return $transaction;
    }

    public function debit(
        Wallet $wallet,
        int|float|string $amount,
        WalletTransactionCategory $category,
        string $reference,
        ?Model $source = null,
        ?string $description = null,
        ?User $createdBy = null,
        array $meta = [],
    ): WalletTransaction {
        $minor = Money::minor($amount);

        $this->assertPositive($minor);

        if (! $wallet->isActive()) {
            $reason = $wallet->status === WalletStatus::Frozen
                ? ($wallet->freeze_reason ?? 'Spending is temporarily paused.')
                : null;

            throw new WalletFrozen($reason);
        }

        $hotel = $wallet->hotel;

        if ($hotel === null) {
            throw new WalletException('This wallet has no hotel.');
        }

        // Spend limits intentionally not enforced.

        $transaction = $this->runIdempotent($reference, $wallet, function () use (
            $wallet,
            $minor,
            $category,
            $reference,
            $source,
            $description,
            $createdBy,
            $meta,
        ): WalletTransaction {
            $locked = $this->lockWallet($wallet);
            $before = Money::minor((string) $locked->balance);
            $after = $before - $minor;

            $locked->forceFill(['balance' => Money::format($after)])->save();

            return WalletTransaction::create([
                'team_id' => $locked->team_id,
                'wallet_id' => $locked->id,
                'type' => WalletTransactionType::Debit,
                'category' => $category,
                'amount' => Money::format($minor),
                'balance_before' => Money::format($before),
                'balance_after' => Money::format($after),
                'reference' => $reference,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'description' => $description ?? $category->label().' from wallet',
                'meta' => $meta !== [] ? $meta : null,
                'created_by' => $createdBy?->id,
                'created_at' => now(),
            ]);
        });

        $this->notifyMovement($transaction, $category);

        return $transaction;
    }

    /**
     * @return array{debit: WalletTransaction, credit: WalletTransaction}
     */
    public function transfer(
        Wallet $from,
        Wallet $to,
        int|float|string $amount,
        string $reference,
        ?string $description = null,
        ?User $createdBy = null,
    ): array {
        if ($from->team_id !== $to->team_id || $from->id === $to->id) {
            throw new WalletException('Wallet transfers must stay within one hotel and between two wallets.');
        }

        $minor = Money::minor($amount);

        return DB::transaction(function () use ($from, $to, $minor, $reference, $description, $createdBy): array {
            $debit = $this->debit(
                wallet: $from,
                amount: $minor,
                category: WalletTransactionCategory::Transfer,
                reference: $reference.'-DEBIT',
                description: $description ?? 'Transfer to another wallet',
                createdBy: $createdBy,
                meta: ['transfer_reference' => $reference],
            );

            $credit = $this->credit(
                wallet: $to,
                amount: $minor,
                category: WalletTransactionCategory::Transfer,
                reference: $reference.'-CREDIT',
                description: $description ?? 'Transfer from another wallet',
                createdBy: $createdBy,
                meta: ['transfer_reference' => $reference],
            );

            return ['debit' => $debit, 'credit' => $credit];
        });
    }

    public function freeze(Wallet $wallet, string $reason, ?User $actor = null): Wallet
    {
        $wallet->forceFill([
            'status' => WalletStatus::Frozen,
            'freeze_reason' => $reason,
        ])->save();

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $actor?->id,
            'action' => 'wallet.frozen',
            'description' => 'Froze wallet '.$wallet->id.': '.$reason,
            'meta' => ['wallet_id' => $wallet->id, 'reason' => $reason],
            'ip' => request()->ip(),
        ]);

        $this->notifyOwner($wallet, new WalletFrozenNotification($wallet, $reason));

        return $wallet;
    }

    public function unfreeze(Wallet $wallet, ?User $actor = null): Wallet
    {
        $wallet->forceFill([
            'status' => WalletStatus::Active,
            'freeze_reason' => null,
        ])->save();

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $actor?->id,
            'action' => 'wallet.unfrozen',
            'description' => 'Unfroze wallet '.$wallet->id.'.',
            'meta' => ['wallet_id' => $wallet->id],
            'ip' => request()->ip(),
        ]);

        return $wallet;
    }

    public function reverse(
        WalletTransaction $transaction,
        string $reference,
        ?User $actor = null,
        ?string $description = null,
    ): WalletTransaction {
        $alreadyReversed = WalletTransaction::withoutHotelScope()
            ->whereJsonContains('meta->reversal_of', $transaction->reference)
            ->exists();

        if ($alreadyReversed) {
            $existing = WalletTransaction::withoutHotelScope()->where('reference', $reference)->first();

            if ($existing !== null) {
                return $existing;
            }

            throw new WalletException('This wallet transaction has already been reversed.');
        }

        $wallet = $transaction->wallet;

        if ($wallet === null) {
            throw new WalletException('The original wallet transaction has no wallet.');
        }

        $amount = Money::major(Money::minor((string) $transaction->amount));
        $meta = ['reversal_of' => $transaction->reference];

        $reversal = $transaction->type === WalletTransactionType::Credit
            ? $this->debit(
                wallet: $wallet,
                amount: $amount,
                category: WalletTransactionCategory::Reversal,
                reference: $reference,
                source: $transaction,
                description: $description ?? 'Reversal of '.$transaction->reference,
                createdBy: $actor,
                meta: $meta,
            )
            : $this->credit(
                wallet: $wallet,
                amount: $amount,
                category: WalletTransactionCategory::Reversal,
                reference: $reference,
                source: $transaction,
                description: $description ?? 'Reversal of '.$transaction->reference,
                createdBy: $actor,
                meta: $meta,
            );

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $actor?->id,
            'action' => 'wallet.reversal',
            'description' => 'Reversed wallet transaction '.$transaction->reference.'.',
            'meta' => ['wallet_id' => $wallet->id, 'reversal_reference' => $reversal->reference],
            'ip' => request()->ip(),
        ]);

        return $reversal;
    }

    /**
     * Compare a wallet's cached balance with the sum of its ledger.
     *
     * @return array{wallet: Wallet, expected: int, actual: int, difference: int}
     */
    public function reconcileWallet(Wallet $wallet): array
    {
        $expected = Money::minor((string) (WalletTransaction::withoutHotelScope()
            ->where('wallet_id', $wallet->id)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE -amount END), 0) as ledger_balance',
                [WalletTransactionType::Credit->value],
            )
            ->value('ledger_balance') ?? 0));
        $actual = Money::minor((string) $wallet->balance);

        return [
            'wallet' => $wallet,
            'expected' => $expected,
            'actual' => $actual,
            'difference' => $expected - $actual,
        ];
    }

    public function syncBalance(Wallet $wallet, ?User $actor = null): int
    {
        $result = $this->reconcileWallet($wallet);

        if ($result['difference'] === 0) {
            return 0;
        }

        $wallet->forceFill(['balance' => Money::format($result['expected'])])->save();

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $actor?->id,
            'action' => 'wallet.reconciled',
            'description' => 'Reconciled wallet balance by '.Money::format($result['difference']).'.',
            'meta' => [
                'wallet_id' => $wallet->id,
                'expected' => Money::format($result['expected']),
                'previous' => Money::format($result['actual']),
            ],
            'ip' => request()->ip(),
        ]);

        return $result['difference'];
    }

    /**
     * Approve a pending adjustment requested by another staff member.
     * The approver must differ from the requester (second-person check).
     */
    public function approvePendingAdjustment(WalletAdjustment $adjustment, User $approvedBy): WalletTransaction
    {
        abort_unless($adjustment->status === WalletAdjustmentStatus::Pending, 422, 'This adjustment is no longer pending.');
        abort_if((int) $adjustment->requested_by === (int) $approvedBy->id, 403, 'A different staff member must approve this adjustment.');

        $wallet = $adjustment->wallet;
        abort_if($wallet === null, 422, 'This adjustment has no wallet.');

        $transaction = $adjustment->type === 'credit'
            ? $this->credit(
                wallet: $wallet,
                amount: $adjustment->amount,
                category: WalletTransactionCategory::Adjustment,
                reference: 'WALLET-ADJ-'.$adjustment->id,
                description: $adjustment->reason,
                createdBy: $approvedBy,
            )
            : $this->debit(
                wallet: $wallet,
                amount: $adjustment->amount,
                category: WalletTransactionCategory::Adjustment,
                reference: 'WALLET-ADJ-'.$adjustment->id,
                description: $adjustment->reason,
                createdBy: $approvedBy,
            );

        $adjustment->forceFill([
            'status' => WalletAdjustmentStatus::Approved,
            'approved_by' => $approvedBy->id,
        ])->save();

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $approvedBy->id,
            'action' => 'wallet.adjustment.approved',
            'description' => 'Approved a pending wallet adjustment of '.$adjustment->amount.'.',
            'meta' => [
                'wallet_id' => $wallet->id,
                'adjustment_id' => $adjustment->id,
                'requested_by' => $adjustment->requested_by,
                'transaction_id' => $transaction->id,
            ],
            'ip' => request()->ip(),
        ]);

        return $transaction;
    }

    public function rejectPendingAdjustment(WalletAdjustment $adjustment, User $reviewer): WalletAdjustment
    {
        abort_unless($adjustment->status === WalletAdjustmentStatus::Pending, 422, 'This adjustment is no longer pending.');
        abort_if((int) $adjustment->requested_by === (int) $reviewer->id, 403, 'A different staff member must review this adjustment.');

        $adjustment->forceFill([
            'status' => WalletAdjustmentStatus::Rejected,
            'approved_by' => $reviewer->id,
        ])->save();

        AuditLog::create([
            'team_id' => $adjustment->team_id,
            'user_id' => $reviewer->id,
            'action' => 'wallet.adjustment.rejected',
            'description' => 'Rejected a pending wallet adjustment.',
            'meta' => ['wallet_id' => $adjustment->wallet_id, 'adjustment_id' => $adjustment->id],
            'ip' => request()->ip(),
        ]);

        return $adjustment;
    }

    public function markAdjustmentApproved(
        Wallet $wallet,
        int|float|string $amount,
        string $reason,
        ?User $requestedBy,
        User $approvedBy,
        bool $credit,
    ): WalletTransaction {
        $reference = 'WALLET-ADJ-'.Str::upper(Str::random(12));

        $transaction = $credit
            ? $this->credit(
                wallet: $wallet,
                amount: $amount,
                category: WalletTransactionCategory::Adjustment,
                reference: $reference,
                description: $reason,
                createdBy: $approvedBy,
            )
            : $this->debit(
                wallet: $wallet,
                amount: $amount,
                category: WalletTransactionCategory::Adjustment,
                reference: $reference,
                description: $reason,
                createdBy: $approvedBy,
            );

        $adjustment = WalletAdjustment::create([
            'team_id' => $wallet->team_id,
            'wallet_id' => $wallet->id,
            'type' => $credit ? 'credit' : 'debit',
            'amount' => Money::format(Money::minor($amount)),
            'reason' => $reason,
            'requested_by' => $requestedBy?->id ?? $approvedBy->id,
            'approved_by' => $approvedBy->id,
            'status' => WalletAdjustmentStatus::Approved,
        ]);

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $approvedBy->id,
            'action' => 'wallet.adjustment.approved',
            'description' => 'Approved a wallet '.($credit ? 'credit' : 'debit').' of '.Money::format(Money::minor($amount)).'.',
            'meta' => [
                'wallet_id' => $wallet->id,
                'requested_by' => $requestedBy?->id,
                'reason' => $reason,
                'transaction_id' => $transaction->id,
                'adjustment_id' => $adjustment->id,
                'status' => WalletAdjustmentStatus::Approved->value,
            ],
            'ip' => request()->ip(),
        ]);

        return $transaction;
    }

    private function getOrCreateUserWallet(Team $hotel, User $user): Wallet
    {
        return Wallet::withoutHotelScope()->firstOrCreate([
            'team_id' => $hotel->id,
            'user_id' => $user->id,
        ], [
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'balance' => '0.00',
            'status' => WalletStatus::Active,
        ]);
    }

    private function lockWallet(Wallet $wallet): Wallet
    {
        /** @var Wallet $locked */
        $locked = Wallet::withoutHotelScope()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

        return $locked;
    }

    private function assertPositive(int $minor): void
    {
        if ($minor <= 0) {
            throw new WalletException('The wallet amount must be greater than zero.');
        }
    }

    /**
     * Run a ledger mutation once. A unique reference is the idempotency key.
     */
    private function runIdempotent(string $reference, Wallet $wallet, callable $callback): WalletTransaction
    {
        $existing = WalletTransaction::withoutHotelScope()->where('reference', $reference)->first();

        if ($existing !== null) {
            $this->assertSameWallet($existing, $wallet);

            return $existing;
        }

        try {
            return DB::transaction($callback, 3);
        } catch (UniqueConstraintViolationException) {
            $existing = WalletTransaction::withoutHotelScope()->where('reference', $reference)->first();

            if ($existing === null) {
                throw new WalletException('The wallet transaction could not be recorded.');
            }

            $this->assertSameWallet($existing, $wallet);

            return $existing;
        }
    }

    private function assertSameWallet(WalletTransaction $transaction, Wallet $wallet): void
    {
        if ($transaction->wallet_id !== $wallet->id) {
            throw new WalletException('This wallet reference belongs to another wallet.');
        }
    }

    private function notifyMovement(WalletTransaction $transaction, WalletTransactionCategory $category): void
    {
        $notification = match ($category) {
            WalletTransactionCategory::Topup,
            WalletTransactionCategory::Bonus,
            WalletTransactionCategory::Refund => new WalletToppedUp($transaction),
            WalletTransactionCategory::Payment,
            WalletTransactionCategory::Transfer => new WalletDebited($transaction),
            WalletTransactionCategory::Adjustment => new WalletAdjusted($transaction),
            default => null,
        };

        if ($notification !== null) {
            $this->notifyOwner($transaction->wallet, $notification);
        }

        $this->alertOnSuspiciousActivity($transaction);

        if ($transaction->type === WalletTransactionType::Debit) {
            $wallet = $transaction->wallet;
            $hotel = $wallet?->hotel;

            if ($wallet !== null && $hotel !== null) {
                $threshold = $this->settings->lowBalanceThreshold($hotel);

                if ($threshold !== null
                    && Money::minor((string) $transaction->balance_before) > $threshold
                    && Money::minor((string) $transaction->balance_after) <= $threshold) {
                    $this->notifyOwner($wallet, new WalletLowBalance($transaction));
                }
            }
        }
    }

    private function alertOnSuspiciousActivity(WalletTransaction $transaction): void
    {
        $wallet = $transaction->wallet;
        $hotel = $wallet?->hotel;

        if ($wallet === null || $hotel === null) {
            return;
        }

        $limit = $this->settings->suspiciousHourlyLimit($hotel);

        $count = WalletTransaction::withoutHotelScope()
            ->where('wallet_id', $wallet->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($count < $limit) {
            return;
        }

        // Alert at most once per hour per wallet.
        $alreadyAlerted = AuditLog::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('action', 'wallet.suspicious_activity')
            ->whereJsonContains('meta->wallet_id', $wallet->id)
            ->where('created_at', '>=', now()->subHour())
            ->exists();

        if ($alreadyAlerted) {
            return;
        }

        AuditLog::create([
            'team_id' => $hotel->id,
            'user_id' => null,
            'action' => 'wallet.suspicious_activity',
            'description' => 'Wallet '.$wallet->id.' had '.$count.' movements in the last hour.',
            'meta' => ['wallet_id' => $wallet->id, 'movements_last_hour' => $count],
            'ip' => request()->ip(),
        ]);

        $staff = $hotel->members()
            ->wherePivotIn('role', [TeamRole::Owner->value, TeamRole::Manager->value])
            ->get();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new SuspiciousWalletActivity($wallet, $count));
        }
    }

    private function notifyOwner(?Wallet $wallet, object $notification): void
    {
        if ($wallet === null) {
            return;
        }

        $user = $wallet->user ?? $wallet->guest?->user;
        $email = $wallet->guest?->email;

        if ($user !== null) {
            $user->notify($notification);

            return;
        }

        if (filled($email)) {
            Notification::route('mail', $email)->notify($notification);
        }
    }
}
