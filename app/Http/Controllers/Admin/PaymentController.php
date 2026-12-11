<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\RefundStatus;
use App\Enums\TeamPermission;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RefundPaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\Wallets\WalletSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly WalletSettings $walletSettings) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Payment::class);

        $payments = $this->filtered($request)
            ->with(['payable', 'gateway'])
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Payment $payment) => $this->data($payment));

        return Inertia::render('admin/payments/index', [
            'payments' => $payments,
            'filters' => [
                'status' => $request->string('status')->toString(),
                'provider' => $request->string('provider')->toString(),
                'from' => $request->string('from')->toString(),
                'to' => $request->string('to')->toString(),
            ],
            'statuses' => collect(PaymentStatus::cases())
                ->map(fn (PaymentStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values()
                ->all(),
            'providers' => collect(PaymentProvider::cases())
                ->map(fn (PaymentProvider $provider) => ['value' => $provider->value, 'label' => $provider->label()])
                ->values()
                ->all(),
            'summary' => [
                'collected' => (float) Payment::query()->whereIn('status', [
                    PaymentStatus::Successful,
                    PaymentStatus::PartiallyRefunded,
                ])->sum('amount'),
                'refunded' => (float) Payment::query()->whereIn('status', [
                    PaymentStatus::Refunded,
                    PaymentStatus::PartiallyRefunded,
                ])->sum('amount'),
                'failed' => (int) Payment::query()->where('status', PaymentStatus::Failed)->count(),
            ],
        ]);
    }

    public function export(Request $request, string $currentTeam): StreamedResponse
    {
        Gate::authorize('viewAny', Payment::class);

        $filename = 'payments-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($request): void {
            $handle = fopen('php://output', 'w+');
            fputcsv($handle, ['Reference', 'Gateway reference', 'Provider', 'Status', 'Amount', 'Fee', 'Currency', 'Paid at', 'Created at', 'Payable']);

            $this->filtered($request)
                ->with('payable')
                ->latest()
                ->chunk(200, function ($payments) use ($handle): void {
                    foreach ($payments as $payment) {
                        fputcsv($handle, [
                            $payment->reference,
                            $payment->maskedGatewayReference(),
                            $payment->provider?->value,
                            $payment->status?->value,
                            (string) $payment->amount,
                            (string) $payment->fee,
                            $payment->currency,
                            $payment->paid_at?->toDateTimeString(),
                            $payment->created_at?->toDateTimeString(),
                            $payment->payable_type !== null && $payment->payable !== null
                                ? class_basename($payment->payable_type).' '.(string) (data_get($payment->payable, 'reference') ?? data_get($payment->payable, 'order_number') ?? $payment->payable->getKey())
                                : null,
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function receipt(string $currentTeam, string $payment): \Symfony\Component\HttpFoundation\Response
    {
        $record = Payment::query()->with(['payable', 'hotel', 'refunds'])->where('reference', $payment)->firstOrFail();
        Gate::authorize('view', $record);

        $pdf = Pdf::loadView('payments.receipt-pdf', [
            'payment' => $record,
            'hotel' => $record->hotel,
        ]);

        return $pdf->download('payment-'.$record->reference.'.pdf');
    }

    private function filtered(Request $request): Builder
    {
        // Hotel-payment holders see booking/wallet payments; restaurant-
        // payment holders see order payments; report viewers see all.
        $user = $request->user();
        $hotel = currentHotel();
        $canHotel = $user !== null && $hotel !== null && $user->hasHotelPermission(TeamPermission::TakeHotelPayments, $hotel);
        $canRestaurant = $user !== null && $hotel !== null && $user->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $hotel);
        $canReports = $user !== null && $hotel !== null && $user->hasHotelPermission(TeamPermission::ViewReports, $hotel);
        $orderType = (new Order)->getMorphClass();

        return Payment::query()
            ->when(! $canReports && $canHotel && ! $canRestaurant, fn ($query) => $query->where('payable_type', '!=', $orderType))
            ->when(! $canReports && $canRestaurant && ! $canHotel, fn ($query) => $query->where('payable_type', $orderType))
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->when($request->string('provider')->toString(), fn ($query, string $provider) => $query->where('provider', $provider))
            ->when($request->string('from')->toString(), fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->string('to')->toString(), fn ($query, string $to) => $query->whereDate('created_at', '<=', $to));
    }

    public function refund(RefundPaymentRequest $request, string $currentTeam, string $payment): RedirectResponse
    {
        $record = Payment::query()->where('reference', $payment)->firstOrFail();
        Gate::authorize('refund', $record);

        $destination = $record->provider === PaymentProvider::Wallet
            ? RefundDestination::Wallet
            : RefundDestination::from((string) $request->input('destination', 'original'));

        try {
            app(PaymentService::class)->refund(
                payment: $record,
                amount: (float) $request->input('amount'),
                reason: (string) $request->input('reason'),
                processedBy: $request->user(),
                destination: $destination,
            );
        } catch (PaymentGatewayException|WalletException $exception) {
            return back()->withErrors(['refund' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund issued successfully.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function data(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'reference' => $payment->reference,
            'gatewayReference' => $payment->maskedGatewayReference(),
            'provider' => $payment->provider?->value ?? '—',
            'providerLabel' => $payment->provider?->label() ?? '—',
            'status' => $payment->status?->value ?? 'pending',
            'statusLabel' => $payment->status?->label() ?? 'Pending',
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'paidAt' => $payment->paid_at?->toDateTimeString(),
            'booking' => $payment->payable_type !== null && $payment->payable !== null
                ? (string) data_get($payment->payable, 'reference')
                : null,
            'refundable' => $payment->isSuccessful()
                && ($payment->provider?->isOnline() === true || $payment->provider === PaymentProvider::Wallet)
                && (float) $payment->amount > (float) $payment->refunds()
                    ->where('status', RefundStatus::Completed)
                    ->sum('amount'),
            'refundToWallet' => $payment->provider === PaymentProvider::Wallet
                || ($payment->hotel !== null && $this->walletSettings->enabled($payment->hotel)
                    && $this->walletSettings->refundToWalletByDefault($payment->hotel)),
            'defaultRefundDestination' => $payment->provider === PaymentProvider::Wallet
                ? RefundDestination::Wallet->value
                : RefundDestination::Original->value,
        ];
    }
}
