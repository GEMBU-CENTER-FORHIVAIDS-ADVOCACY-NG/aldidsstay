<?php

namespace App\Http\Controllers\Wallet;

use App\Enums\PaymentProvider;
use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Team;
use App\Models\WalletTopup;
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

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly WalletSettings $settings,
        private readonly PaymentService $payments,
        private readonly PaymentSettings $gateways,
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
            ],
            'types' => $this->options(WalletTransactionType::cases()),
            'categories' => $this->options(WalletTransactionCategory::cases()),
            'rules' => $this->settings->presentation($hotelModel),
            'topupUrl' => route('public.wallet.topup', $hotelModel->slug),
            'statementUrl' => route('public.wallet.statement', $hotelModel->slug),
            'pinUrl' => route('public.wallet.pin', $hotelModel->slug),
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

    public function storeTopup(Request $request, string $hotel): RedirectResponse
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

        return redirect()->away($checkout->checkoutUrl);
    }

    public function setPin(Request $request, string $hotel): RedirectResponse
    {
        $hotelModel = $this->hotel($hotel);
        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());

        $validated = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
        ]);

        $this->wallets->setPin($wallet, $validated['pin']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet PIN updated.')]);

        return back();
    }

    public function statement(Request $request, string $hotel): Response
    {
        $hotelModel = $this->hotel($hotel);
        $wallet = $this->wallets->walletForUser($hotelModel, $request->user());

        $rows = $wallet->transactions()->latest()->get();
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
            'pin' => ['sometimes', 'digits_between:4,6'],
        ]);

        try {
            $this->payments->payBookingWithWallet(
                booking: $reservation,
                amount: $validated['amount'],
                actor: $request->user(),
                pin: $validated['pin'] ?? null,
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
            'hasPin' => $wallet->pin_hash !== null,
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
