<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Wallet;
use App\Models\WalletTopup;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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
            ->with(['user', 'guest'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereHas('user', fn ($user) => $user
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('guest', fn ($guest) => $guest
                            ->where('full_name', 'like', '%'.$search.'%')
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

    public function show(string $currentTeam, Wallet $wallet): Response
    {
        Gate::authorize('view', $wallet);

        return Inertia::render('admin/wallets/show', [
            'wallet' => $this->walletData($wallet),
            'holder' => [
                'name' => $wallet->user?->name ?? $wallet->guest?->full_name ?? 'Guest',
                'email' => $wallet->user?->email ?? $wallet->guest?->email,
                'phone' => $wallet->user?->phone ?? $wallet->guest?->phone,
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

        $this->wallets->credit(
            wallet: $wallet,
            amount: $minor,
            category: WalletTransactionCategory::Topup,
            reference: 'FD-TOPUP-'.$topup->id,
            source: $topup,
            description: 'Front desk top-up via '.$validated['method'],
            createdBy: $request->user(),
            meta: ['method' => $validated['method'], 'reason' => $validated['reason'] ?? null],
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
            'holderName' => $wallet->user?->name ?? $wallet->guest?->full_name ?? 'Guest',
            'holderEmail' => $wallet->user?->email ?? $wallet->guest?->email,
            'holderPhone' => $wallet->user?->phone ?? $wallet->guest?->phone,
            'createdAt' => $wallet->created_at?->toDayDateTimeString(),
        ];
    }
}
