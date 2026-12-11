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

class FlutterwaveGateway implements PaymentGatewayDriver
{
    private const BASE_URL = 'https://api.flutterwave.com/v3';

    public function __construct(private readonly PaymentGatewayConfig $config) {}

    public function config(): PaymentGatewayConfig
    {
        return $this->config;
    }

    public function initialize(Payment $payment, string $callbackUrl, array $customer = []): PaymentCheckout
    {
        $email = $customer['email'] ?? null;

        if (! filled($email)) {
            throw new PaymentGatewayException('A customer email is required for Flutterwave.');
        }

        $response = $this->http()->post(self::BASE_URL.'/payments', array_filter([
            'tx_ref' => $payment->reference,
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'redirect_url' => $callbackUrl,
            'customer' => [
                'email' => $email,
                'name' => $customer['name'] ?? $email,
            ],
            'meta' => [
                'payment_reference' => $payment->reference,
            ],
            'customizations' => array_filter([
                'title' => data_get($this->config->extra, 'checkout_title'),
                'description' => data_get($this->config->extra, 'checkout_description'),
            ]),
        ], fn ($value) => $value !== null && $value !== []));

        if ($response->failed()) {
            throw new PaymentGatewayException('Flutterwave initialization failed: '.$this->errorMessage($response));
        }

        $checkoutUrl = $response->json('data.link');

        if (! is_string($checkoutUrl) || $checkoutUrl === '') {
            throw new PaymentGatewayException('Flutterwave did not return a checkout URL.');
        }

        return new PaymentCheckout(
            checkoutUrl: $checkoutUrl,
            gatewayReference: (string) ($response->json('data.id') ?: $payment->reference),
        );
    }

    public function verify(Payment $payment): PaymentVerification
    {
        $reference = $payment->gateway_reference ?: $payment->reference;
        $response = $this->http()->get(self::BASE_URL.'/transactions/'.rawurlencode($reference).'/verify');

        if ($response->failed()) {
            throw new PaymentGatewayException('Flutterwave verification failed: '.$this->errorMessage($response));
        }

        $status = (string) ($response->json('data.status') ?? 'unknown');
        $raw = $response->json() ?? [];

        return new PaymentVerification(
            successful: in_array(strtolower($status), ['successful', 'success'], true),
            gatewayReference: (string) ($response->json('data.id') ?: $reference),
            amount: is_numeric($response->json('data.amount')) ? round((float) $response->json('data.amount'), 2) : null,
            currency: filled($response->json('data.currency'))
                ? strtoupper((string) $response->json('data.currency'))
                : null,
            status: $status,
            raw: is_array($raw) ? $raw : [],
        );
    }

    public function refund(Payment $payment, float $amount, ?string $reason = null): GatewayRefund
    {
        $reference = $payment->gateway_reference ?: $payment->reference;
        $response = $this->http()->post(
            self::BASE_URL.'/transactions/'.rawurlencode($reference).'/refund',
            array_filter(['amount' => $amount, 'reason' => $reason]),
        );

        if ($response->failed()) {
            throw new PaymentGatewayException('Flutterwave refund failed: '.$this->errorMessage($response));
        }

        return new GatewayRefund(
            successful: strtolower((string) $response->json('status')) === 'success',
            gatewayReference: $response->json('data.id') !== null ? (string) $response->json('data.id') : null,
            raw: $response->json() ?? [],
        );
    }

    public function handleWebhook(Request $request): ?WebhookPaymentEvent
    {
        $hash = (string) $request->header('verif-hash', '');

        if (! hash_equals((string) $this->config->webhookSecret, $hash)) {
            return null;
        }

        $event = (string) $request->input('event', '');
        $data = $request->input('data');

        if (! is_array($data) || ! in_array($event, ['charge.completed', 'transfer.completed'], true)) {
            return null;
        }

        $reference = data_get($data, 'tx_ref') ?: data_get($data, 'reference');

        if (! filled($reference)) {
            return null;
        }

        $status = strtolower((string) (data_get($data, 'status') ?? ''));
        $successful = in_array($status, ['successful', 'success'], true);

        return new WebhookPaymentEvent(
            eventId: (string) ($request->header('x-flw-webhook-id') ?: hash('sha256', $request->getContent())),
            paymentReference: (string) $reference,
            successful: $successful,
            amount: is_numeric(data_get($data, 'amount')) ? round((float) data_get($data, 'amount'), 2) : null,
            currency: filled(data_get($data, 'currency'))
                ? strtoupper((string) data_get($data, 'currency'))
                : null,
            status: $status !== '' ? $status : $event,
            raw: $request->all(),
        );
    }

    public function testConnection(): bool
    {
        return $this->http()->get(self::BASE_URL.'/banks/NG')->successful();
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) $this->config->secretKey)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 250, throw: false);
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== '' ? $message : 'HTTP '.$response->status();
    }
}
