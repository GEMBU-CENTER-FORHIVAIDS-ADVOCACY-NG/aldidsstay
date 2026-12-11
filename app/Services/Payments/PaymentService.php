<?php

namespace App\Services\Payments;

use App\Data\PaymentCheckout;
use App\Data\PaymentVerification;
use App\Data\WebhookPaymentEvent;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\RefundStatus;
use App\Enums\WalletTopupStatus;
use App\Enums\WalletTransactionCategory;
use App\Exceptions\PaymentGatewayException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTopup;
use App\Notifications\PaymentReceived;
use App\Notifications\PaymentReceivedOrder;
use App\Notifications\PaymentRefunded;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * The single entry point for creating and settling hotel payments. All amount
 * decisions are made here; the browser only chooses a provider and a type.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentManager $manager,
        private readonly WalletService $wallets,
        private readonly WalletSettings $walletSettings,
    ) {}

    public function generateReference(): string
    {
        do {
            $reference = 'PAY-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Payment::withoutHotelScope()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * The amount is always derived from the booking's own totals.
     */
    public function bookingAmount(Booking $booking, string $type): float
    {
        $outstanding = $booking->outstandingAmount();

        if ($outstanding <= 0) {
            throw new PaymentGatewayException('This booking has no outstanding balance.');
        }

        $depositPercent = (float) Setting::get(
            'payments.deposit_percent',
            config('hotel.booking.deposit_percent', 30),
        );

        $deposit = round(((float) $booking->total * $depositPercent) / 100, 2);

        return round($type === 'full' ? $outstanding : min($outstanding, $deposit), 2);
    }

    public function createBookingPayment(
        Booking $booking,
        PaymentProvider $provider,
        float $amount,
        ?User $createdBy = null,
    ): Payment {
        $hotel = $booking->hotel ?? currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('This booking has no hotel.');
        }

        $config = $this->manager->gateway($provider, $hotel)->config();

        return Payment::create([
            'team_id' => $hotel->id,
            'reference' => $this->generateReference(),
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'payment_gateway_id' => $config->id,
            'provider' => $provider,
            'amount' => $amount,
            'fee' => 0,
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'status' => PaymentStatus::Pending,
            'channel' => 'online',
            'created_by' => $createdBy?->id,
        ]);
    }

    /**
     * Record a front-desk settlement (cash, card terminal or bank transfer).
     * The amount is capped at the booking's live outstanding balance so a
     * stale form cannot overpay a folio.
     */
    public function recordOfflineBookingPayment(
        Booking $booking,
        PaymentProvider $provider,
        float $amount,
        ?User $createdBy = null,
        ?string $reference = null,
    ): Payment {
        abort_if($provider->isOnline() || $provider === PaymentProvider::Wallet, 422, 'Choose an offline payment method.');

        $hotel = $booking->hotel ?? currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('This booking has no hotel.');
        }

        $payment = DB::transaction(function () use (
            $booking, $provider, $amount, $createdBy, $reference, $hotel,
        ): Payment {
            /** @var Booking $locked */
            $locked = Booking::withoutHotelScope()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $outstanding = $locked->outstandingAmount();

            if ($amount <= 0 || $amount > $outstanding + 0.01) {
                throw new PaymentGatewayException('The payment amount must be between 0.01 and '.number_format(max(0, $outstanding), 2).'.');
            }

            $recordReference = $reference ?: $this->generateReference();

            $payment = Payment::create([
                'team_id' => $hotel->id,
                'reference' => $recordReference,
                'payable_type' => $locked->getMorphClass(),
                'payable_id' => $locked->id,
                'provider' => $provider,
                'amount' => min($amount, $outstanding),
                'fee' => 0,
                'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
                'status' => PaymentStatus::Successful,
                'channel' => 'offline',
                'method' => $provider->value,
                'paid_at' => now(),
                'created_by' => $createdBy?->id,
            ]);

            $this->applyToBooking($locked, (float) $payment->amount);

            return $payment;
        });

        $this->notifyPayer($payment);
        $this->earnLoyaltyForPayment($payment);

        return $payment;
    }

    private function earnLoyaltyForPayment(Payment $payment): void
    {
        $payable = $payment->payable;
        $hotel = $payment->hotel;

        if ($hotel === null || (! $payable instanceof Booking && ! $payable instanceof Order)) {
            return;
        }

        try {
            app(LoyaltyService::class)->earn(
                hotel: $hotel,
                user: $payable->user,
                guest: $payable->guest,
                customer: $payable instanceof Order ? $payable->customer : null,
                amountMinor: Money::minor((string) $payment->amount),
                reference: 'LOYALTY-EARN-'.$payment->id,
                source: $payment,
                description: 'Points earned for payment '.$payment->reference.'.',
            );
        } catch (\Throwable) {
            // Loyalty earning must never break payment settlement.
        }
    }

    public function createWalletTopupPayment(
        WalletTopup $topup,
        PaymentProvider $provider,
        ?User $createdBy = null,
    ): Payment {
        $wallet = $topup->wallet;
        $hotel = $wallet?->hotel ?? currentHotel();

        if ($wallet === null || $hotel === null) {
            throw new PaymentGatewayException('This wallet top-up has no hotel.');
        }

        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');
        abort_if($topup->status !== WalletTopupStatus::Pending, 422, 'This top-up is no longer pending.');

        $config = $this->manager->gateway($provider, $hotel)->config();

        return Payment::create([
            'team_id' => $hotel->id,
            'reference' => $this->generateReference(),
            'payable_type' => $topup->getMorphClass(),
            'payable_id' => $topup->id,
            'payment_gateway_id' => $config->id,
            'provider' => $provider,
            'amount' => $topup->amount,
            'fee' => 0,
            'currency' => $wallet->currency ?: ($hotel->currency ?: config('hotel.currency', 'NGN')),
            'status' => PaymentStatus::Pending,
            'channel' => 'online',
            'created_by' => $createdBy?->id,
        ]);
    }

    public function createOrderPayment(
        Order $order,
        PaymentProvider $provider,
        float $amount,
        ?User $createdBy = null,
    ): Payment {
        $hotel = $order->hotel ?? currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('This order has no hotel.');
        }

        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        $amount = round($amount, 2);
        $outstanding = $order->outstandingAmount();

        if ($amount <= 0 || $amount > $outstanding + 0.01) {
            throw new PaymentGatewayException('The payment amount must be between 0.01 and '.number_format(max(0, $outstanding), 2).'.');
        }

        $config = $this->manager->gateway($provider, $hotel)->config();

        return Payment::create([
            'team_id' => $hotel->id,
            'reference' => $this->generateReference(),
            'payable_type' => $order->getMorphClass(),
            'payable_id' => $order->id,
            'payment_gateway_id' => $config->id,
            'provider' => $provider,
            'amount' => $amount,
            'fee' => 0,
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'status' => PaymentStatus::Pending,
            'channel' => 'online',
            'created_by' => $createdBy?->id,
        ]);
    }

    /**
     * Settle a booking with the guest's wallet. The ledger debit and the payment
     * row are created in one transaction and share an idempotency reference.
     */
    public function payBookingWithWallet(
        Booking $booking,
        int|float|string $amount,
        ?User $actor = null,
    ): Payment {
        $hotel = $booking->hotel ?? currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('This booking has no hotel.');
        }

        $minor = Money::minor($amount);

        if ($minor <= 0 || $minor > Money::minor((string) $booking->outstandingAmount())) {
            throw new PaymentGatewayException('The wallet amount must match the outstanding booking balance.');
        }

        $wallet = $this->wallets->findForOwner($hotel, $booking->user, $booking->guest);

        if ($wallet === null) {
            throw new PaymentGatewayException('No wallet is available for this guest.');
        }

        $reference = 'WALLET-BOOKING-'.$booking->id.'-'.$minor;

        $payment = Payment::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('reference', $reference)
            ->first();

        if ($payment !== null) {
            return $payment;
        }

        $payment = DB::transaction(function () use (
            $hotel,
            $booking,
            $wallet,
            $minor,
            $actor,
            $reference,
        ): Payment {
            $this->wallets->debit(
                wallet: $wallet,
                amount: $minor,
                category: WalletTransactionCategory::Payment,
                reference: 'WTX-'.$reference,
                source: $booking,
                description: 'Wallet payment for booking '.$booking->reference,
                createdBy: $actor,
                meta: ['payment_reference' => $reference],
            );

            $record = Payment::create([
                'team_id' => $hotel->id,
                'reference' => $reference,
                'payable_type' => $booking->getMorphClass(),
                'payable_id' => $booking->id,
                'provider' => PaymentProvider::Wallet,
                'amount' => Money::format($minor),
                'fee' => 0,
                'currency' => $wallet->currency ?: ($hotel->currency ?: config('hotel.currency', 'NGN')),
                'status' => PaymentStatus::Successful,
                'channel' => 'wallet',
                'method' => 'wallet',
                'paid_at' => now(),
                'created_by' => $actor?->id,
                'raw_response' => ['wallet_id' => $wallet->id],
            ]);

            $this->applyToBooking($booking, Money::major($minor));

            return $record;
        });

        $this->notifyPayer($payment);

        return $payment;
    }

    /**
     * Settle an order from a hotel wallet. The wallet debit and payment record
     * are atomic and share an idempotent reference, like booking payments.
     */
    public function payOrderWithWallet(
        Order $order,
        int|float|string $amount,
        ?User $actor = null,
        ?Wallet $wallet = null,
        ?string $reference = null,
    ): Payment {
        $hotel = $order->hotel ?? currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('This order has no hotel.');
        }

        $minor = Money::minor($amount);

        if ($minor <= 0 || $minor > Money::minor((string) $order->outstandingAmount())) {
            throw new PaymentGatewayException('The wallet amount must match the outstanding order balance.');
        }

        if ($wallet === null) {
            $wallet = $this->wallets->findForOwner($hotel, $order->user, $order->guest);

            if ($wallet === null && $order->customer_id !== null) {
                $order->loadMissing('customer');
                if ($order->customer !== null) {
                    $wallet = $this->wallets->walletForCustomer($hotel, $order->customer);
                }
            }
        }

        if ($wallet === null || $wallet->team_id !== $hotel->id) {
            throw new PaymentGatewayException('Select a wallet for this order, or attach a guest/customer with a wallet.');
        }

        $reference ??= 'WALLET-ORDER-'.$order->id.'-'.Str::upper(Str::random(6));

        $existing = Payment::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('reference', $reference)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $payment = DB::transaction(function () use (
            $hotel,
            $order,
            $wallet,
            $minor,
            $actor,
            $reference,
        ): Payment {
            $this->wallets->debit(
                wallet: $wallet,
                amount: $minor,
                category: WalletTransactionCategory::Payment,
                reference: 'WTX-'.$reference,
                source: $order,
                description: 'Wallet payment for order '.$order->order_number,
                createdBy: $actor,
                meta: ['payment_reference' => $reference],
            );

            return Payment::create([
                'team_id' => $hotel->id,
                'reference' => $reference,
                'payable_type' => $order->getMorphClass(),
                'payable_id' => $order->id,
                'provider' => PaymentProvider::Wallet,
                'amount' => Money::format($minor),
                'fee' => 0,
                'currency' => $wallet->currency ?: ($hotel->currency ?: config('hotel.currency', 'NGN')),
                'status' => PaymentStatus::Successful,
                'channel' => 'wallet',
                'method' => 'wallet',
                'paid_at' => now(),
                'created_by' => $actor?->id,
                'raw_response' => ['wallet_id' => $wallet->id],
            ]);
        });

        AuditLog::create([
            'team_id' => $hotel->id,
            'user_id' => $actor?->id,
            'action' => 'orders.wallet_payment',
            'description' => 'Order '.$order->order_number.' paid from wallet '.$wallet->id.'.',
            'meta' => ['order_id' => $order->id, 'payment_reference' => $payment->reference],
            'ip' => request()->ip(),
        ]);

        return $payment;
    }

    /**
     * @param  array{email?: string, name?: string}  $customer
     */
    public function initialize(Payment $payment, string $callbackUrl, array $customer = []): PaymentCheckout
    {
        $hotel = $payment->hotel ?? currentHotel();
        $provider = $payment->provider;

        if ($hotel === null || $provider === null || ! $provider->isOnline()) {
            throw new PaymentGatewayException('This payment cannot be initialized online.');
        }

        try {
            $checkout = $this->manager
                ->gateway($provider, $hotel)
                ->initialize($payment, $callbackUrl, $customer);

            $payment->update([
                'gateway_reference' => $checkout->gatewayReference,
                'raw_response' => ['initialization' => $checkout->gatewayReference],
            ]);

            return $checkout;
        } catch (PaymentGatewayException $exception) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'raw_response' => ['error' => $exception->getMessage()],
            ]);

            throw $exception;
        } catch (RequestException $exception) {
            $message = $this->friendlyGatewayMessage($exception->response, $provider);

            $payment->update([
                'status' => PaymentStatus::Failed,
                'raw_response' => ['error' => $message, 'gateway_status' => $exception->response?->status()],
            ]);

            throw new PaymentGatewayException($message, previous: $exception);
        } catch (ConnectionException $exception) {
            $message = 'Could not connect to '.$provider->label().' right now. Please try again.';

            $payment->update([
                'status' => PaymentStatus::Failed,
                'raw_response' => ['error' => $message],
            ]);

            throw new PaymentGatewayException($message, previous: $exception);
        }
    }

    public function verify(Payment $payment): bool
    {
        $hotel = $payment->hotel ?? currentHotel();
        $provider = $payment->provider;

        if ($hotel === null || $provider === null) {
            return false;
        }

        try {
            $verification = $this->manager
                ->gateway($provider, $hotel, requireEnabled: false)
                ->verify($payment);
        } catch (RequestException $exception) {
            throw new PaymentGatewayException(
                $this->friendlyGatewayMessage($exception->response, $provider),
                previous: $exception,
            );
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException(
                'Could not connect to '.$provider->label().' to confirm the payment. Please try again.',
                previous: $exception,
            );
        }

        $result = $this->applyVerification($payment, $verification);

        if ($result['newly_paid']) {
            $this->notifyPayer($payment->fresh() ?? $payment);
            $this->earnLoyaltyForPayment($payment->fresh() ?? $payment);
        }

        return $result['ok'];
    }

    /**
     * Idempotently settle a payment from a verified webhook.
     */
    public function handleWebhook(Team $hotel, PaymentProvider $provider, WebhookPaymentEvent $event): void
    {
        $record = PaymentWebhookEvent::withoutHotelScope()->firstOrCreate(
            [
                'team_id' => $hotel->id,
                'provider' => $provider->value,
                'event_id' => $event->eventId,
            ],
            [
                'payload' => $event->raw,
                'signature_valid' => true,
            ],
        );

        if ($record->processed_at !== null) {
            return;
        }

        $payment = Payment::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where(function ($query) use ($event) {
                $query->where('reference', $event->paymentReference)
                    ->orWhere('gateway_reference', $event->paymentReference);
            })
            ->first();

        if ($payment === null) {
            $record->update([
                'processed_at' => now(),
                'error' => 'Payment reference not found for this hotel.',
            ]);

            return;
        }

        $verification = new PaymentVerification(
            successful: $event->successful,
            gatewayReference: $event->paymentReference,
            amount: $event->amount,
            currency: $event->currency,
            status: $event->status,
            raw: $event->raw,
        );

        $result = $this->applyVerification($payment, $verification);

        $record->update([
            'processed_at' => now(),
            'error' => $result['error'],
        ]);

        if ($result['newly_paid']) {
            $this->notifyPayer($payment->fresh() ?? $payment);
            $this->earnLoyaltyForPayment($payment->fresh() ?? $payment);
        }
    }

    public function recordInvalidWebhook(
        Team $hotel,
        PaymentProvider $provider,
        string $eventId,
        array $payload,
        string $error = 'Invalid signature or unsupported event.',
    ): void {
        PaymentWebhookEvent::withoutHotelScope()->firstOrCreate(
            [
                'team_id' => $hotel->id,
                'provider' => $provider->value,
                'event_id' => $eventId,
            ],
            [
                'payload' => $payload,
                'signature_valid' => false,
                'processed_at' => now(),
                'error' => $error,
            ],
        );
    }

    /**
     * @return array{ok: bool, newly_paid: bool, error: ?string}
     */
    private function applyVerification(Payment $payment, PaymentVerification $verification): array
    {
        if (! $verification->successful) {
            Payment::withoutHotelScope()
                ->whereKey($payment->id)
                ->where('status', PaymentStatus::Pending->value)
                ->update([
                    'status' => PaymentStatus::Failed->value,
                    'raw_response' => ['verification' => $verification->raw],
                ]);

            return ['ok' => false, 'newly_paid' => false, 'error' => 'Gateway reported an unsuccessful payment.'];
        }

        if ($verification->amount !== null
            && abs($verification->amount - (float) $payment->amount) > 0.01) {
            return [
                'ok' => false,
                'newly_paid' => false,
                'error' => sprintf(
                    'Amount mismatch: expected %.2f, received %.2f.',
                    (float) $payment->amount,
                    $verification->amount,
                ),
            ];
        }

        if ($verification->currency !== null
            && strtoupper($verification->currency) !== strtoupper((string) $payment->currency)) {
            return [
                'ok' => false,
                'newly_paid' => false,
                'error' => 'Currency mismatch: expected '.$payment->currency.', received '.$verification->currency.'.',
            ];
        }

        $newlyPaid = false;

        DB::transaction(function () use ($payment, $verification, &$newlyPaid) {
            /** @var Payment $locked */
            $locked = Payment::withoutHotelScope()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status?->isSuccessful()) {
                return;
            }

            $newlyPaid = true;

            $locked->forceFill([
                'status' => PaymentStatus::Successful,
                'gateway_reference' => $verification->gatewayReference ?: $locked->gateway_reference,
                'raw_response' => $verification->raw,
                'paid_at' => now(),
            ])->save();

            $payable = $locked->payable;

            if ($payable instanceof Booking) {
                $this->applyToBooking($payable, (float) $locked->amount);
            } elseif ($payable instanceof WalletTopup) {
                $this->applyToWalletTopup($payable, $locked);
            } elseif ($payable instanceof Order) {
                AuditLog::create([
                    'team_id' => $locked->team_id,
                    'user_id' => null,
                    'action' => 'orders.payment_verified',
                    'description' => 'Online payment verified for order '.$payable->order_number.'.',
                    'meta' => ['order_id' => $payable->id, 'payment_reference' => $locked->reference],
                    'ip' => request()->ip(),
                ]);
            }
        });

        return ['ok' => true, 'newly_paid' => $newlyPaid, 'error' => null];
    }

    private function applyToWalletTopup(WalletTopup $topup, Payment $payment): void
    {
        /** @var WalletTopup $locked */
        $locked = WalletTopup::withoutHotelScope()->whereKey($topup->id)->lockForUpdate()->firstOrFail();

        if ($locked->status === WalletTopupStatus::Successful) {
            return;
        }

        $wallet = $locked->wallet;

        if ($wallet === null) {
            return;
        }

        $hotel = $wallet->hotel;

        if ($hotel === null) {
            return;
        }

        $amount = Money::minor((string) $payment->amount);
        $bonus = $this->walletSettings->bonusFor($hotel, $amount);
        $maxBalance = $this->walletSettings->maxBalance($hotel);
        $currentBalance = Money::minor((string) $wallet->balance);
        $headroom = max(0, $maxBalance - $currentBalance);
        $creditedAmount = min($amount, $headroom);
        $creditedBonus = min($bonus, max(0, $headroom - $creditedAmount));

        if ($creditedAmount > 0) {
            $this->wallets->credit(
                wallet: $wallet,
                amount: $creditedAmount,
                category: WalletTransactionCategory::Topup,
                reference: 'TOPUP-'.$locked->id.'-PAYMENT',
                source: $payment,
                description: 'Online wallet top-up',
                meta: ['payment_reference' => $payment->reference],
            );
        }

        if ($creditedBonus > 0) {
            $this->wallets->credit(
                wallet: $wallet,
                amount: $creditedBonus,
                category: WalletTransactionCategory::Bonus,
                reference: 'TOPUP-'.$locked->id.'-BONUS',
                source: $payment,
                description: 'Top-up bonus',
                meta: ['payment_reference' => $payment->reference],
            );
        }

        $locked->forceFill([
            'payment_id' => $payment->id,
            'bonus_amount' => Money::format($creditedBonus),
            'status' => WalletTopupStatus::Successful,
        ])->save();

        if ($creditedAmount < $amount || $creditedBonus < $bonus) {
            AuditLog::create([
                'team_id' => $hotel->id,
                'user_id' => null,
                'action' => 'wallet.topup.capped',
                'description' => 'Top-up credited up to the maximum wallet balance.',
                'meta' => [
                    'payment_reference' => $payment->reference,
                    'wallet_id' => $wallet->id,
                    'requested_amount' => Money::format($amount),
                    'credited_amount' => Money::format($creditedAmount),
                    'requested_bonus' => Money::format($bonus),
                    'credited_bonus' => Money::format($creditedBonus),
                ],
                'ip' => request()->ip(),
            ]);
        }
    }

    private function friendlyGatewayMessage(?Response $response, PaymentProvider $provider): string
    {
        $status = $response?->status();
        $message = strtolower((string) ($response?->json('message') ?? ''));

        if ($status === 401 || str_contains($message, 'invalid key')) {
            return $provider->label().' payment is not configured correctly. Please contact the hotel.';
        }

        if ($status === 403) {
            return $provider->label().' rejected this payment request. Please contact the hotel.';
        }

        if ($status !== null && $status >= 500) {
            return $provider->label().' is temporarily unavailable. Please try again later.';
        }

        return 'We could not start the online payment right now. Please try again or contact the hotel.';
    }

    private function applyToBooking(Booking $booking, float $amount): void
    {
        $depositPaid = round((float) $booking->deposit_paid + $amount, 2);
        $maximum = round((float) $booking->total + (float) $booking->charges()->sum('amount'), 2);

        $changes = ['deposit_paid' => min($depositPaid, $maximum)];

        if ($booking->status === BookingStatus::Pending) {
            $changes['status'] = BookingStatus::Confirmed;
        }

        $booking->forceFill($changes)->save();
    }

    /**
     * Refund part or all of a settled payment, either to the original gateway
     * or back into the guest's hotel wallet.
     */
    public function refund(
        Payment $payment,
        float $amount,
        string $reason,
        ?User $processedBy = null,
        RefundDestination $destination = RefundDestination::Original,
    ): Refund {
        if (! $payment->isSuccessful()) {
            throw new PaymentGatewayException('Only a successful payment can be refunded.');
        }

        $provider = $payment->provider;
        $hotel = $payment->hotel;
        $toWallet = $destination === RefundDestination::Wallet;

        if ($hotel === null || $provider === null) {
            throw new PaymentGatewayException('This payment cannot be refunded.');
        }

        if (! $toWallet && ! $provider->isOnline()) {
            throw new PaymentGatewayException('This payment cannot be refunded online.');
        }

        $wallet = $toWallet ? $this->walletForPayment($payment) : null;

        if ($toWallet && $wallet === null) {
            throw new PaymentGatewayException('No wallet is available for this refund.');
        }

        $alreadyRefunded = (float) $payment->refunds()
            ->where('status', RefundStatus::Completed)
            ->sum('amount');
        $available = round((float) $payment->amount - $alreadyRefunded, 2);

        if ($amount <= 0 || $amount > $available) {
            throw new PaymentGatewayException('The refund amount must be between 0.01 and '.number_format($available, 2).'.');
        }

        $refund = Refund::create([
            'team_id' => $hotel->id,
            'payment_id' => $payment->id,
            'amount' => $amount,
            'reason' => $reason,
            'destination' => $destination,
            'wallet_id' => $wallet?->id,
            'status' => RefundStatus::Pending,
            'processed_by' => $processedBy?->id,
        ]);

        $gatewayReference = null;

        if (! $toWallet) {
            try {
                $result = $this->manager
                    ->gateway($provider, $hotel, requireEnabled: false)
                    ->refund($payment, $amount, $reason);
            } catch (PaymentGatewayException $exception) {
                $refund->update(['status' => RefundStatus::Failed]);

                throw $exception;
            }

            if (! $result->successful) {
                $refund->update([
                    'status' => RefundStatus::Failed,
                    'gateway_reference' => $result->gatewayReference,
                ]);

                throw new PaymentGatewayException('The gateway declined the refund.');
            }

            $gatewayReference = $result->gatewayReference;
        }

        DB::transaction(function () use (
            $refund,
            $payment,
            $amount,
            $hotel,
            $processedBy,
            $wallet,
            $destination,
            $gatewayReference,
        ): void {
            /** @var Refund $locked */
            $locked = Refund::withoutHotelScope()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === RefundStatus::Completed) {
                return;
            }

            if ($wallet !== null) {
                $this->wallets->credit(
                    wallet: $wallet,
                    amount: $amount,
                    category: WalletTransactionCategory::Refund,
                    reference: 'REFUND-'.$locked->id.'-WALLET',
                    source: $locked,
                    description: 'Refund to wallet for '.$payment->reference,
                    createdBy: $processedBy,
                    meta: ['refund_id' => $locked->id, 'payment_reference' => $payment->reference],
                );
            }

            $locked->forceFill([
                'status' => RefundStatus::Completed,
                'gateway_reference' => $gatewayReference,
                'processed_at' => now(),
            ])->save();

            /** @var Payment $freshPayment */
            $freshPayment = Payment::withoutHotelScope()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $totalRefunded = (float) $freshPayment->refunds()
                ->where('status', RefundStatus::Completed)
                ->sum('amount');

            $freshPayment->forceFill([
                'status' => $totalRefunded >= (float) $freshPayment->amount - 0.01
                    ? PaymentStatus::Refunded
                    : PaymentStatus::PartiallyRefunded,
            ])->save();

            $booking = $freshPayment->payable;

            if ($booking instanceof Booking) {
                $booking->forceFill([
                    'deposit_paid' => max(0, round((float) $booking->deposit_paid - $amount, 2)),
                ])->save();
            }

            AuditLog::create([
                'team_id' => $hotel->id,
                'user_id' => $processedBy?->id,
                'action' => 'payments.refund.completed',
                'description' => 'Issued a '.($destination === RefundDestination::Wallet ? 'wallet' : 'gateway')
                    .' refund of '.number_format($amount, 2).' '.$freshPayment->currency.'.',
                'meta' => [
                    'payment_reference' => $freshPayment->reference,
                    'refund_id' => $locked->id,
                    'amount' => $amount,
                    'destination' => $destination->value,
                ],
                'ip' => request()->ip(),
            ]);
        });

        $fresh = $payment->fresh() ?? $payment;
        $this->notifyRefund($fresh, $amount);

        return $refund->fresh() ?? $refund;
    }

    private function walletForPayment(Payment $payment): ?Wallet
    {
        $payable = $payment->payable;

        if ($payable instanceof WalletTopup) {
            return $payable->wallet;
        }

        if (! $payable instanceof Booking && ! $payable instanceof Order) {
            return null;
        }

        $hotel = $payment->hotel ?? $payable->hotel;

        if ($hotel === null) {
            return null;
        }

        $wallet = $this->wallets->findForOwner($hotel, $payable->user, $payable->guest);

        if ($wallet === null && $payable instanceof Order && $payable->customer !== null) {
            $wallet = $this->wallets->walletForCustomer($hotel, $payable->customer);
        }

        return $wallet;
    }

    private function notifyRefund(Payment $payment, float $amount): void
    {
        $booking = $payment->payable;

        if (! $booking instanceof Booking) {
            return;
        }

        $notification = new PaymentRefunded($payment, $booking, $amount);

        if ($booking->user !== null) {
            $booking->user->notify($notification);

            return;
        }

        $email = $booking->guest?->email;

        if (filled($email)) {
            Notification::route('mail', $email)->notify($notification);
        }
    }

    private function notifyPayer(Payment $payment): void
    {
        $booking = $payment->payable;

        if ($booking instanceof Order) {
            $notification = new PaymentReceivedOrder($payment, $booking);

            if ($booking->user !== null) {
                $booking->user->notify($notification);

                return;
            }

            $email = $booking->guest?->email;

            if (filled($email)) {
                Notification::route('mail', $email)->notify($notification);
            }

            return;
        }

        if (! $booking instanceof Booking) {
            return;
        }

        $notification = new PaymentReceived($payment, $booking);

        if ($booking->user !== null) {
            $booking->user->notify($notification);

            return;
        }

        $email = $booking->guest?->email;

        if (filled($email)) {
            Notification::route('mail', $email)->notify($notification);
        }
    }
}
