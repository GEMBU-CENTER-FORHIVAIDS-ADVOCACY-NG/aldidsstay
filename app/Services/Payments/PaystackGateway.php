<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayDriver;
use App\Data\GatewayRefund;
use App\Data\PaymentCheckout;
use App\Data\PaymentGatewayConfig;
use App\Data\PaymentVerification;
use App\Data\WebhookPaymentEvent;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class PaystackGateway implements PaymentGatewayDriver
{
    private const BASE_URL = 'https://api.paystack.co';

    public function __construct(private readonly PaymentGatewayConfig $config) {}

    public function config(): PaymentGatewayConfig
    {
        return $this->config;
    }

    public function initialize(Payment $payment, string $callbackUrl, array $customer = []): PaymentCheckout
    {
        $email = $customer['email'] ?? null;

        if (! filled($email)) {
            throw new PaymentGatewayException('A customer email is required for Paystack.');
        }

        $response = $this->http()->post(self::BASE_URL.'/transaction/initialize', [
            'email' => $email,
            'amount' => $this->toMinorUnits((float) $payment->amount),
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'callback_url' => $callbackUrl,
            'metadata' => [
                'payment_reference' => $payment->reference,
                'customer_name' => $customer['name'] ?? null,
            ],
        ]);

        if ($response->failed()) {
            throw new PaymentGatewayException('Paystack initialization failed: '.$this->errorMessage($response));
        }

        $checkoutUrl = $response->json('data.authorization_url');

        if (! is_string($checkoutUrl) || $checkoutUrl === '') {
            throw new PaymentGatewayException('Paystack did not return a checkout URL.');
        }

        return new PaymentCheckout(
            checkoutUrl: $checkoutUrl,
            gatewayReference: (string) ($response->json('data.reference') ?: $payment->reference),
        );
    }

    public function verify(Payment $payment): PaymentVerification
    {
        $reference = $payment->gateway_reference ?: $payment->reference;
        $response = $this->http()->get(self::BASE_URL.'/transaction/verify/'.rawurlencode($reference));

        if ($response->failed()) {
            throw new PaymentGatewayException('Paystack verification failed: '.$this->errorMessage($response));
        }

        $status = (string) ($response->json('data.status') ?? 'unknown');
        $raw = $response->json() ?? [];

        return new PaymentVerification(
            successful: $status === 'success',
            gatewayReference: (string) ($response->json('data.reference') ?: $reference),
            amount: $this->fromMinorUnits($response->json('data.amount')),
            currency: $response->json('data.currency') ? strtoupper((string) $response->json('data.currency')) : null,
            status: $status,
            raw: is_array($raw) ? $raw : [],
        );
    }

    public function refund(Payment $payment, float $amount, ?string $reason = null): GatewayRefund
    {
        $reference = $payment->gateway_reference ?: $payment->reference;
        $response = $this->http()->post(self::BASE_URL.'/refund', array_filter([
            'transaction' => $reference,
            'amount' => $this->toMinorUnits($amount),
            'reason' => $reason,
        ]));

        if ($response->failed()) {
            throw new PaymentGatewayException('Paystack refund failed: '.$this->errorMessage($response));
        }

        return new GatewayRefund(
            successful: (bool) $response->json('status'),
            gatewayReference: $response->json('data.id') !== null ? (string) $response->json('data.id') : null,
            raw: $response->json() ?? [],
        );
    }

    public function handleWebhook(Request $request): ?WebhookPaymentEvent
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('x-paystack-signature', '');

        if (! hash_equals(hash_hmac('sha512', $payload, (string) $this->config->webhookSecret), $signature)) {
            return null;
        }

        $event = (string) $request->input('event', '');
        $data = $request->input('data');

        if (! is_array($data) || ! in_array($event, ['charge.success', 'charge.failure'], true)) {
            return null;
        }

        $reference = data_get($data, 'reference');

        if (! filled($reference)) {
            return null;
        }

        $successful = $event === 'charge.success' && data_get($data, 'status') === 'success';

        return new WebhookPaymentEvent(
            eventId: (string) ($request->header('x-paystack-event-id') ?: hash('sha256', $payload)),
            paymentReference: (string) $reference,
            successful: $successful,
            amount: $this->fromMinorUnits(data_get($data, 'amount')),
            currency: filled(data_get($data, 'currency'))
                ? strtoupper((string) data_get($data, 'currency'))
                : null,
            status: (string) (data_get($data, 'status') ?? $event),
            raw: $request->all(),
        );
    }

    public function testConnection(): bool
    {
        return $this->http()->get(self::BASE_URL.'/bank', ['perPage' => 1])->successful();
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) $this->config->secretKey)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 250, throw: false);
    }

    private function toMinorUnits(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function fromMinorUnits(mixed $amount): ?float
    {
        return is_numeric($amount) ? round(((float) $amount) / 100, 2) : null;
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== '' ? $message : 'HTTP '.$response->status();
    }
}
