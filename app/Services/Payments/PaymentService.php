<?php

namespace App\Services\Payments;

use App\Data\PaymentCheckout;
use App\Data\PaymentVerification;
use App\Data\WebhookPaymentEvent;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\PaymentGatewayException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PaymentReceived;
use App\Notifications\PaymentRefunded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * The single entry point for creating and settling hotel payments. All amount
 * decisions are made here; the browser only chooses a provider and a type.
 */
class PaymentService
{
    public function __construct(private readonly PaymentManager $manager) {}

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
        }
    }

    public function verify(Payment $payment): bool
    {
        $hotel = $payment->hotel ?? currentHotel();
        $provider = $payment->provider;

        if ($hotel === null || $provider === null) {
            return false;
        }

        $verification = $this->manager
            ->gateway($provider, $hotel, requireEnabled: false)
            ->verify($payment);

        $result = $this->applyVerification($payment, $verification);

        if ($result['newly_paid']) {
            $this->notifyPayer($payment->fresh() ?? $payment);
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

            $booking = $locked->payable;

            if ($booking instanceof Booking) {
                $this->applyToBooking($booking, (float) $locked->amount);
            }
        });

        return ['ok' => true, 'newly_paid' => $newlyPaid, 'error' => null];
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
     * Refund part or all of a settled payment through the hotel's gateway.
     */
    public function refund(Payment $payment, float $amount, string $reason, ?User $processedBy = null): Refund
    {
        if (! $payment->isSuccessful()) {
            throw new PaymentGatewayException('Only a successful payment can be refunded.');
        }

        $provider = $payment->provider;
        $hotel = $payment->hotel;

        if ($provider === null || ! $provider->isOnline() || $hotel === null) {
            throw new PaymentGatewayException('This payment cannot be refunded online.');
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
            'status' => RefundStatus::Pending,
            'processed_by' => $processedBy?->id,
        ]);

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

        DB::transaction(function () use ($refund, $payment, $amount, $hotel, $processedBy, $result) {
            /** @var Refund $locked */
            $locked = Refund::withoutHotelScope()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === RefundStatus::Completed) {
                return;
            }

            $locked->forceFill([
                'status' => RefundStatus::Completed,
                'gateway_reference' => $result->gatewayReference,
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
                'description' => 'Issued a refund of '.number_format($amount, 2).' '.$freshPayment->currency.'.',
                'meta' => [
                    'payment_reference' => $freshPayment->reference,
                    'refund_id' => $locked->id,
                    'amount' => $amount,
                ],
                'ip' => request()->ip(),
            ]);
        });

        $fresh = $payment->fresh() ?? $payment;
        $this->notifyRefund($fresh, $amount);

        return $refund->fresh() ?? $refund;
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
