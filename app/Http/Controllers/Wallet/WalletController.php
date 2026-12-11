<?php

namespace App\Http\Controllers\Wallet;

use App\Enums\PaymentProvider;
use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Enums\WalletWithdrawalStatus;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletWithdrawal;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Loyalty\LoyaltySettings;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly WalletSettings $settings,
        private readonly PaymentService $payments,
        private readonly PaymentSettings $gateways,
        private readonly LoyaltyService $loyalty,
        private readonly LoyaltySettings $loyaltySettings,
    ) {}

    public function index(Request $request, string $hotel): InertiaResponse
    {
        $hotelModel = $this->hotel($hotel);
        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());

        $transactions = $wallet->transactions()
            ->when($request->string('type')->toString(), fn ($query, string $type) => $query->where('type', $type))
            ->when(
                $request->string('category')->toString(),
                fn ($query, string $category) => $query->where('category', $category),
            )
            ->when($request->string('from')->toString(), fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->string('to')->toString(), fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($transaction) => $this->transactionData($transaction));

        $topups = WalletTopup::query()
            ->where('wallet_id', $wallet->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (WalletTopup $topup) => [
                'id' => $topup->id,
                'amount' => (float) $topup->amount,
                'bonus' => (float) $topup->bonus_amount,
                'status' => $topup->status?->value ?? 'pending',
                'statusLabel' => $topup->status?->label() ?? 'Pending',
                'createdAt' => $topup->created_at?->toDayDateTimeString(),
                'provider' => $topup->payment?->provider?->label(),
            ]);

        return Inertia::render('public/wallet/index', [
            'hotelSlug' => $hotelModel->slug,
            'wallet' => $this->walletData($wallet),
            'transactions' => $transactions,
            'topups' => $topups,
            'filters' => [
                'type' => $request->string('type')->toString(),
                'category' => $request->string('category')->toString(),
                'from' => $request->string('from')->toString(),
                'to' => $request->string('to')->toString(),
            ],
            'types' => $this->options(WalletTransactionType::cases()),
            'categories' => $this->options(WalletTransactionCategory::cases()),
            'rules' => $this->settings->presentation($hotelModel),
            'loyalty' => $this->loyaltyData($hotelModel, $request->user()),
            'providers' => collect($this->gateways->available($hotelModel))
                ->map(fn ($config) => ['value' => $config->provider->value, 'label' => $config->provider->label()])
                ->values()->all(),
            'withdrawals' => $wallet->withdrawals()->latest()->limit(10)->get()->map(fn (WalletWithdrawal $withdrawal) => [
                'id' => $withdrawal->id,
                'amount' => (float) $withdrawal->amount,
                'status' => $withdrawal->status?->value,
                'statusLabel' => $withdrawal->status?->label(),
                'bankName' => $withdrawal->bank_name,
                'createdAt' => $withdrawal->created_at?->toDayDateTimeString(),
            ])->values()->all(),
            'topupUrl' => route('public.wallet.topup', $hotelModel->slug),
            'statementUrl' => route('public.wallet.statement', $hotelModel->slug),
            'csrfToken' => csrf_token(),
        ]);
    }

    public function topup(Request $request, string $hotel): InertiaResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->settings->enabled($hotelModel), 404);

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $providers = collect($this->gateways->available($hotelModel))
            ->map(fn ($config) => [
                'value' => $config->provider->value,
                'label' => $config->provider->label(),
            ])
            ->values()
            ->all();

        return Inertia::render('public/wallet/topup', [
            'wallet' => $this->walletData($wallet),
            'providers' => $providers,
            'rules' => $this->settings->presentation($hotelModel),
            'hotelSlug' => $hotelModel->slug,
            'csrfToken' => csrf_token(),
            'actionUrl' => route('public.wallet.topups.store', $hotelModel->slug),
        ]);
    }

    public function storeTopup(Request $request, string $hotel): BaseResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->settings->enabled($hotelModel), 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        $provider = PaymentProvider::from($validated['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        $minor = Money::minor((string) $validated['amount']);

        abort_if($minor < $this->settings->minTopup($hotelModel), 422, 'The top-up amount is too small.');
        abort_if($minor > $this->settings->maxTopup($hotelModel), 422, 'The top-up amount is too large.');

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());

        abort_if(
            Money::minor((string) $wallet->balance) + $minor > $this->settings->maxBalance($hotelModel),
            422,
            'This top-up would exceed the maximum wallet balance.',
        );

        try {
            $topup = WalletTopup::create([
                'team_id' => $hotelModel->id,
                'wallet_id' => $wallet->id,
                'amount' => Money::format($minor),
                'bonus_amount' => '0.00',
                'status' => WalletTopupStatus::Pending,
            ]);

            $payment = $this->payments->createWalletTopupPayment($topup, $provider, $request->user());

            $callback = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotelModel->slug, 'payment' => $payment->reference],
            );

            $checkout = $this->payments->initialize($payment, $callback, [
                'email' => $request->user()->email,
                'name' => $request->user()->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()])->withInput();
        }

        return Inertia::location($checkout->checkoutUrl);
    }

    public function transactionDetail(Request $request, string $hotel, string $transaction): InertiaResponse
    {
        $hotelModel = $this->hotel($hotel);
        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $model = $wallet->transactions()->whereKey($transaction)->firstOrFail();
        $model->loadMissing('source');

        $source = $model->source;
        $sourceLabel = null;
        $sourceReference = null;

        if ($source !== null) {
            $sourceReference = data_get($source, 'reference') ?? data_get($source, 'order_number') ?? null;
            $sourceLabel = class_basename($model->source_type).($sourceReference !== null ? ' '.$sourceReference : '');
        }

        return Inertia::render('public/wallet/transaction', [
            'hotelSlug' => $hotelModel->slug,
            'transaction' => array_merge($this->transactionData($model), [
                'balanceBefore' => (float) $model->balance_before,
                'sourceLabel' => $sourceLabel,
                'sourceReference' => $sourceReference,
                'meta' => $model->meta,
                'paymentReference' => $model->meta['payment_reference'] ?? null,
            ]),
            'wallet' => $this->walletData($wallet),
        ]);
    }

    public function retryTopup(Request $request, string $hotel, string $topup): BaseResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->settings->enabled($hotelModel), 404);

        $validated = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        $provider = PaymentProvider::from($validated['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $model = $wallet->topups()->whereKey($topup)->firstOrFail();

        abort_if($model->status === WalletTopupStatus::Successful, 422, 'This top-up already completed.');

        if ($model->status === WalletTopupStatus::Failed) {
            $model->forceFill(['status' => WalletTopupStatus::Pending])->save();
        }

        try {
            $payment = $this->payments->createWalletTopupPayment($model, $provider, $request->user());
            $callback = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotelModel->slug, 'payment' => $payment->reference],
            );
            $checkout = $this->payments->initialize($payment, $callback, [
                'email' => $request->user()->email,
                'name' => $request->user()->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return Inertia::location($checkout->checkoutUrl);
    }

    public function redeemLoyalty(Request $request, string $hotel): RedirectResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->loyaltySettings->enabled($hotelModel), 404);

        $validated = $request->validate([
            'points' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $account = $this->loyalty->accountFor($hotelModel, $request->user());
        abort_if($account === null, 422, 'No loyalty account found.');

        try {
            $this->loyalty->redeemToWallet(
                $account,
                (int) $validated['points'],
                $wallet,
                $validated['reference'] ?? 'LOYALTY-REDEEM-'.$request->user()->id.'-'.now()->timestamp,
                $request->user(),
            );
        } catch (WalletException $exception) {
            return back()->withErrors(['loyalty' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Points redeemed to your wallet.')]);

        return back();
    }

    public function transfer(Request $request, string $hotel): RedirectResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->settings->transfersEnabled($hotelModel), 404, 'Wallet transfers are not enabled at this hotel.');

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);

        $target = User::query()->where('email', strtolower($validated['email']))->first();
        abort_if($target === null, 422, 'No account found for that email.');
        abort_if($target->is($request->user()), 422, 'You cannot transfer to yourself.');

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $targetWallet = $this->wallets->walletForUser($hotelModel, $target);

        try {
            $this->wallets->transfer(
                $wallet,
                $targetWallet,
                (string) $validated['amount'],
                $validated['reference'] ?? 'TRANSFER-'.$wallet->id.'-'.now()->timestamp,
                'Wallet transfer to '.$target->name,
                $request->user(),
            );
        } catch (WalletException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Transfer sent.')]);

        return back();
    }

    public function requestWithdrawal(Request $request, string $hotel): RedirectResponse
    {
        $hotelModel = $this->hotel($hotel);
        abort_unless($this->settings->withdrawalsEnabled($hotelModel), 404, 'Wallet withdrawals are not enabled at this hotel.');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50'],
            'account_name' => ['required', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());
        $minor = Money::minor((string) $validated['amount']);

        abort_if($minor > Money::minor((string) $wallet->balance), 422, 'Withdrawal amount exceeds your wallet balance.');

        WalletWithdrawal::create([
            'team_id' => $hotelModel->id,
            'wallet_id' => $wallet->id,
            'amount' => Money::format($minor),
            'status' => WalletWithdrawalStatus::Pending,
            'bank_name' => $validated['bank_name'],
            'account_number' => $validated['account_number'],
            'account_name' => $validated['account_name'],
            'reason' => $validated['reason'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Withdrawal requested. Our team will review it.')]);

        return back();
    }

    /** @return array<string, mixed>|null */
    private function loyaltyData(Team $hotel, ?User $user): ?array
    {
        if ($user === null || ! $this->loyaltySettings->enabled($hotel)) {
            return null;
        }

        $account = $this->loyalty->accountFor($hotel, $user);

        if ($account === null) {
            return null;
        }

        return [
            'points' => (int) $account->points_balance,
            'lifetimePoints' => (int) $account->lifetime_points,
            'redeemValue' => Money::major($this->loyaltySettings->redeemValueMinor($hotel)),
            'minRedeemPoints' => $this->loyaltySettings->minRedeemPoints($hotel),
            'transactions' => $account->transactions()->latest()->limit(10)->get()->map(fn ($transaction) => [
                'type' => $transaction->type?->value,
                'points' => $transaction->points,
                'balanceAfter' => $transaction->balance_after,
                'description' => $transaction->description,
                'createdAt' => $transaction->created_at?->toDayDateTimeString(),
            ])->values()->all(),
        ];
    }

    public function statement(Request $request, string $hotel): Response
    {
        $hotelModel = $this->hotel($hotel);
        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());

        $rows = $wallet->transactions()
            ->when($request->string('type')->toString(), fn ($query, string $type) => $query->where('type', $type))
            ->when($request->string('category')->toString(), fn ($query, string $category) => $query->where('category', $category))
            ->when($request->string('from')->toString(), fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->string('to')->toString(), fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->latest()
            ->get();
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ['Reference', 'Date', 'Type', 'Category', 'Amount', 'Balance before', 'Balance after', 'Description']);

        foreach ($rows as $transaction) {
            $amount = Money::minor((string) $transaction->amount);

            fputcsv($handle, [
                $transaction->reference,
                $transaction->created_at?->toDateTimeString(),
                $transaction->type?->value,
                $transaction->category?->value,
                Money::format($transaction->type === WalletTransactionType::Debit ? -$amount : $amount),
                (string) $transaction->balance_before,
                (string) $transaction->balance_after,
                $transaction->description,
            ]);
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return response($contents, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="wallet-statement.csv"',
        ]);
    }

    public function payBookingWithWallet(Request $request, string $hotel, string $booking): RedirectResponse
    {
        $hotelModel = $this->hotel($hotel);
        $reservation = Booking::query()->where('reference', $booking)->firstOrFail();

        abort_unless(
            $request->hasValidSignature()
                || $request->user()?->id === $reservation->user_id,
            403,
        );
        abort_if($reservation->status->isCancelled() || $reservation->status->value === 'checked_out', 422);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $this->payments->payBookingWithWallet(
                booking: $reservation,
                amount: $validated['amount'],
                actor: $request->user(),
            );
        } catch (WalletException|PaymentGatewayException $exception) {
            return back()->withErrors(['wallet' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking paid from your wallet.')]);

        return redirect()->to(URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDays(7),
            ['hotel' => $hotelModel->slug, 'booking' => $reservation->reference],
        ));
    }

    private function hotel(string $slug): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->slug === $slug, 404);

        return $hotel;
    }

    /** @return array<string, mixed> */
    private function walletData($wallet): array
    {
        return [
            'id' => $wallet->id,
            'balance' => (float) $wallet->balance,
            'currency' => $wallet->currency,
            'status' => $wallet->status?->value ?? 'active',
            'statusLabel' => $wallet->status?->label() ?? 'Active',
        ];
    }

    /** @return array<string, mixed> */
    private function transactionData($transaction): array
    {
        return [
            'id' => $transaction->id,
            'reference' => $transaction->reference,
            'type' => $transaction->type?->value,
            'category' => $transaction->category?->value,
            'categoryLabel' => $transaction->category?->label(),
            'amount' => (float) $transaction->amount,
            'balanceAfter' => (float) $transaction->balance_after,
            'description' => $transaction->description,
            'createdAt' => $transaction->created_at?->toDayDateTimeString(),
            'source' => $transaction->source_type !== null
                ? class_basename($transaction->source_type).' #'.$transaction->source_id
                : null,
        ];
    }

    /** @return array<int, array{value: string, label: string}> */
    private function options(array $cases): array
    {
        return collect($cases)
            ->map(fn ($case) => ['value' => $case->value, 'label' => $case->label()])
            ->values()
            ->all();
    }
}
