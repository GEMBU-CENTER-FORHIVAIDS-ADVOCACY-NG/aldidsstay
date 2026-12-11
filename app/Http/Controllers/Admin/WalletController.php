<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TeamPermission;
use App\Enums\WalletAdjustmentStatus;
use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletWithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Wallet;
use App\Models\WalletAdjustment;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Orders\PosShiftService;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly WalletSettings $settings,
    ) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Wallet::class);

        $search = $request->string('q')->toString();

        $wallets = Wallet::query()
            ->with(['user', 'guest', 'customer'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereHas('user', fn ($user) => $user
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('guest', fn ($guest) => $guest
                            ->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('customer', fn ($customer) => $customer
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Wallet $wallet) => $this->walletData($wallet));

        return Inertia::render('admin/wallets/index', [
            'wallets' => $wallets,
            'filters' => ['q' => $search],
            'liabilities' => (float) Wallet::query()->sum('balance'),
            'walletCount' => Wallet::query()->count(),
            'currency' => currentHotel()?->currency ?: config('hotel.currency', 'NGN'),
        ]);
    }

    public function export(Request $request, string $currentTeam): StreamedResponse
    {
        Gate::authorize('viewAny', Wallet::class);

        $filename = 'wallet-transactions-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($request): void {
            $handle = fopen('php://output', 'w+');
            fputcsv($handle, ['Reference', 'Wallet', 'Holder', 'Type', 'Category', 'Amount', 'Balance before', 'Balance after', 'Description', 'Created by', 'Created at']);

            WalletTransaction::query()
                ->with(['wallet.user', 'wallet.guest', 'wallet.customer', 'creator'])
                ->when($request->string('type')->toString(), fn ($query, string $type) => $query->where('type', $type))
                ->when($request->string('category')->toString(), fn ($query, string $category) => $query->where('category', $category))
                ->when($request->string('from')->toString(), fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
                ->when($request->string('to')->toString(), fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
                ->latest()
                ->chunk(200, function ($transactions) use ($handle): void {
                    foreach ($transactions as $transaction) {
                        $wallet = $transaction->wallet;
                        fputcsv($handle, [
                            $transaction->reference,
                            $wallet?->id,
                            $wallet?->user?->name ?? $wallet?->guest?->full_name ?? $wallet?->customer?->name,
                            $transaction->type?->value,
                            $transaction->category?->value,
                            (string) $transaction->amount,
                            (string) $transaction->balance_before,
                            (string) $transaction->balance_after,
                            $transaction->description,
                            $transaction->creator?->name,
                            $transaction->created_at?->toDateTimeString(),
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function show(string $currentTeam, Wallet $wallet): Response
    {
        Gate::authorize('view', $wallet);
        $wallet->load(['user', 'guest', 'customer']);

        return Inertia::render('admin/wallets/show', [
            'wallet' => $this->walletData($wallet),
            'holder' => [
                'name' => $wallet->user?->name ?? $wallet->guest?->full_name ?? $wallet->customer?->name ?? 'Guest',
                'email' => $wallet->user?->email ?? $wallet->guest?->email ?? $wallet->customer?->email,
                'phone' => $wallet->user?->phone ?? $wallet->guest?->phone ?? $wallet->customer?->phone,
            ],
            'transactions' => $wallet->transactions()
                ->with('creator')
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($transaction) => [
                    'id' => $transaction->id,
                    'reference' => $transaction->reference,
                    'type' => $transaction->type?->value,
                    'category' => $transaction->category?->value,
                    'categoryLabel' => $transaction->category?->label(),
                    'amount' => (float) $transaction->amount,
                    'balanceAfter' => (float) $transaction->balance_after,
                    'description' => $transaction->description,
                    'createdBy' => $transaction->creator?->name,
                    'createdAt' => $transaction->created_at?->toDayDateTimeString(),
                ]),
            'topups' => $wallet->topups()->latest()->limit(50)->get()->map(fn (WalletTopup $topup) => [
                'id' => $topup->id,
                'amount' => (float) $topup->amount,
                'bonus' => (float) $topup->bonus_amount,
                'status' => $topup->status?->value,
                'statusLabel' => $topup->status?->label(),
                'createdAt' => $topup->created_at?->toDayDateTimeString(),
            ]),
            'adjustments' => $wallet->adjustments()
                ->with(['requester', 'approver'])
                ->latest()
                ->limit(50)
                ->get()
                ->map(fn ($adjustment) => [
                    'id' => $adjustment->id,
                    'type' => $adjustment->type,
                    'amount' => (float) $adjustment->amount,
                    'reason' => $adjustment->reason,
                    'requestedBy' => $adjustment->requester?->name,
                    'approvedBy' => $adjustment->approver?->name,
                    'status' => $adjustment->status?->value,
                    'canApprove' => $adjustment->status?->value === 'pending'
                        && (int) $adjustment->requested_by !== (int) auth()->id()
                        && auth()->user()?->hasHotelPermission(TeamPermission::ManageWallet, $wallet->hotel) === true,
                ]),
            'withdrawals' => $wallet->withdrawals()
                ->with('reviewer')
                ->latest()
                ->limit(50)
                ->get()
                ->map(fn ($withdrawal) => [
                    'id' => $withdrawal->id,
                    'amount' => (float) $withdrawal->amount,
                    'status' => $withdrawal->status?->value,
                    'statusLabel' => $withdrawal->status?->label(),
                    'bankName' => $withdrawal->bank_name,
                    'accountNumber' => $withdrawal->account_number,
                    'accountName' => $withdrawal->account_name,
                    'reviewedBy' => $withdrawal->reviewer?->name,
                    'createdAt' => $withdrawal->created_at?->toDayDateTimeString(),
                ]),
            'rules' => $this->settings->presentation($wallet->hotel),
        ]);
    }

    public function frontDeskTopup(Request $request, string $currentTeam, Wallet $wallet): RedirectResponse
    {
        Gate::authorize('credit', $wallet);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'pos'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $hotel = $wallet->hotel;
        abort_if($hotel === null, 422, 'This wallet has no hotel.');

        $minor = Money::minor((string) $validated['amount']);
        $bonus = $this->settings->bonusFor($hotel, $minor);

        abort_if(
            Money::minor((string) $wallet->balance) + $minor + $bonus > $this->settings->maxBalance($hotel),
            422,
            'This top-up would exceed the maximum wallet balance.',
        );

        $topup = WalletTopup::create([
            'team_id' => $wallet->team_id,
            'wallet_id' => $wallet->id,
            'amount' => Money::format($minor),
            'bonus_amount' => Money::format($bonus),
            'status' => WalletTopupStatus::Successful,
        ]);

        $shift = app(PosShiftService::class)->current();

        $this->wallets->credit(
            wallet: $wallet,
            amount: $minor,
            category: WalletTransactionCategory::Topup,
            reference: 'FD-TOPUP-'.$topup->id,
            source: $topup,
            description: 'Front desk top-up via '.$validated['method'],
            createdBy: $request->user(),
            meta: ['method' => $validated['method'], 'reason' => $validated['reason'] ?? null, 'shift_id' => $shift?->id],
        );

        if ($bonus > 0) {
            $this->wallets->credit(
                wallet: $wallet,
                amount: $bonus,
                category: WalletTransactionCategory::Bonus,
                reference: 'FD-TOPUP-'.$topup->id.'-BONUS',
                source: $topup,
                description: 'Front desk top-up bonus',
                createdBy: $request->user(),
            );
        }

        AuditLog::create([
            'team_id' => $wallet->team_id,
            'user_id' => $request->user()?->id,
            'action' => 'wallet.front_desk_topup',
            'description' => 'Funded a wallet by '.Money::format($minor).' via '.$validated['method'].'.',
            'meta' => [
                'wallet_id' => $wallet->id,
                'topup_id' => $topup->id,
                'method' => $validated['method'],
                'amount' => Money::format($minor),
                'shift_id' => $shift?->id,
            ],
            'ip' => $request->ip(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet funded.')]);

        return back();
    }

    public function adjust(Request $request, string $currentTeam, Wallet $wallet): RedirectResponse
    {
        Gate::authorize('update', $wallet);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['credit', 'debit'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $hotel = $wallet->hotel;
        $threshold = $hotel !== null ? $this->settings->adjustmentApprovalThreshold($hotel) : null;
        $minor = Money::minor((string) $validated['amount']);

        if ($threshold !== null && $minor >= $threshold) {
            WalletAdjustment::create([
                'team_id' => $wallet->team_id,
                'wallet_id' => $wallet->id,
                'type' => $validated['direction'],
                'amount' => Money::format($minor),
                'reason' => $validated['reason'],
                'requested_by' => $request->user()->id,
                'approved_by' => null,
                'status' => WalletAdjustmentStatus::Pending,
            ]);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Large adjustment submitted — a second staff member must approve it.')]);

            return back();
        }

        try {
            $this->wallets->markAdjustmentApproved(
                wallet: $wallet,
                amount: $validated['amount'],
                reason: $validated['reason'],
                requestedBy: $request->user(),
                approvedBy: $request->user(),
                credit: $validated['direction'] === 'credit',
            );
        } catch (\Throwable $exception) {
            return back()->withErrors(['adjustment' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet adjustment applied.')]);

        return back();
    }

    public function approveAdjustment(Request $request, string $currentTeam, Wallet $wallet, string $adjustment): RedirectResponse
    {
        Gate::authorize('update', $wallet);
        $model = $wallet->adjustments()->whereKey($adjustment)->firstOrFail();

        try {
            $this->wallets->approvePendingAdjustment($model, $request->user());
        } catch (\Throwable $exception) {
            return back()->withErrors(['adjustment' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Adjustment approved and applied.')]);

        return back();
    }

    public function rejectAdjustment(Request $request, string $currentTeam, Wallet $wallet, string $adjustment): RedirectResponse
    {
        Gate::authorize('update', $wallet);
        $model = $wallet->adjustments()->whereKey($adjustment)->firstOrFail();

        $this->wallets->rejectPendingAdjustment($model, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Adjustment rejected.')]);

        return back();
    }

    public function approveWithdrawal(Request $request, string $currentTeam, Wallet $wallet, string $withdrawal): RedirectResponse
    {
        Gate::authorize('update', $wallet);
        $model = $wallet->withdrawals()->whereKey($withdrawal)->firstOrFail();

        abort_unless($model->status === WalletWithdrawalStatus::Pending, 422, 'This withdrawal is no longer pending.');

        try {
            $this->wallets->debit(
                wallet: $wallet,
                amount: Money::minor((string) $model->amount),
                category: WalletTransactionCategory::Payment,
                reference: 'WITHDRAW-'.$model->id.'-DEBIT',
                description: 'Wallet withdrawal to '.($model->bank_name ?? 'bank').' '.($model->account_number ?? ''),
                createdBy: $request->user(),
                meta: ['withdrawal_id' => $model->id],
            );
        } catch (\Throwable $exception) {
            return back()->withErrors(['withdrawal' => $exception->getMessage()]);
        }

        $model->forceFill([
            'status' => WalletWithdrawalStatus::Approved,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Withdrawal approved and debited from the wallet.')]);

        return back();
    }

    public function rejectWithdrawal(Request $request, string $currentTeam, Wallet $wallet, string $withdrawal): RedirectResponse
    {
        Gate::authorize('update', $wallet);
        $model = $wallet->withdrawals()->whereKey($withdrawal)->firstOrFail();

        abort_unless($model->status === WalletWithdrawalStatus::Pending, 422, 'This withdrawal is no longer pending.');

        $model->forceFill([
            'status' => WalletWithdrawalStatus::Rejected,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Withdrawal rejected.')]);

        return back();
    }

    public function markWithdrawalPaid(Request $request, string $currentTeam, Wallet $wallet, string $withdrawal): RedirectResponse
    {
        Gate::authorize('update', $wallet);
        $model = $wallet->withdrawals()->whereKey($withdrawal)->firstOrFail();

        abort_unless($model->status === WalletWithdrawalStatus::Approved, 422, 'Only approved withdrawals can be marked paid.');

        $model->forceFill([
            'status' => WalletWithdrawalStatus::Paid,
            'paid_at' => now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Withdrawal marked as paid.')]);

        return back();
    }

    public function topupReceipt(string $currentTeam, Wallet $wallet, string $topup): Response
    {
        Gate::authorize('view', $wallet);
        $model = $wallet->topups()->whereKey($topup)->firstOrFail();
        $transaction = $wallet->transactions()
            ->where('source_type', $model->getMorphClass())
            ->where('source_id', $model->id)
            ->where('category', WalletTransactionCategory::Topup->value)
            ->first();

        return Inertia::render('admin/wallets/topup-receipt', [
            'topup' => [
                'id' => $model->id,
                'amount' => (float) $model->amount,
                'bonus' => (float) $model->bonus_amount,
                'statusLabel' => $model->status?->label(),
                'method' => $transaction?->meta['method'] ?? 'Front desk',
                'shiftId' => $transaction?->meta['shift_id'] ?? null,
                'createdAt' => $model->created_at?->toDayDateTimeString(),
                'reference' => $transaction?->reference,
            ],
            'wallet' => $this->walletData($wallet->loadMissing(['user', 'guest', 'customer'])),
            'hotel' => [
                'name' => currentHotel()?->name ?? config('app.name'),
                'currency' => $wallet->currency,
            ],
        ]);
    }

    public function freeze(Request $request, string $currentTeam, Wallet $wallet): RedirectResponse
    {
        Gate::authorize('freeze', $wallet);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->wallets->freeze($wallet, $validated['reason'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet frozen.')]);

        return back();
    }

    public function unfreeze(Request $request, string $currentTeam, Wallet $wallet): RedirectResponse
    {
        Gate::authorize('freeze', $wallet);

        $this->wallets->unfreeze($wallet, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet unfrozen.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function walletData(Wallet $wallet): array
    {
        return [
            'id' => $wallet->id,
            'balance' => (float) $wallet->balance,
            'currency' => $wallet->currency,
            'status' => $wallet->status?->value ?? 'active',
            'statusLabel' => $wallet->status?->label() ?? 'Active',
            'freezeReason' => $wallet->freeze_reason,
            'holderName' => $wallet->user?->name ?? $wallet->guest?->full_name ?? $wallet->customer?->name ?? 'Guest',
            'holderEmail' => $wallet->user?->email ?? $wallet->guest?->email ?? $wallet->customer?->email,
            'holderPhone' => $wallet->user?->phone ?? $wallet->guest?->phone ?? $wallet->customer?->phone,
            'createdAt' => $wallet->created_at?->toDayDateTimeString(),
        ];
    }
}
