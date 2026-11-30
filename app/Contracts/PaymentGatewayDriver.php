<?php

namespace App\Contracts;

use App\Data\GatewayRefund;
use App\Data\PaymentCheckout;
use App\Data\PaymentGatewayConfig;
use App\Data\PaymentVerification;
use App\Data\WebhookPaymentEvent;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Hotel-owned online payment providers implement this contract. All amounts
 * passed around are major currency units (naira); conversion belongs here.
 */
interface PaymentGatewayDriver
{
    public function config(): PaymentGatewayConfig;

    /**
     * @param  array{email?: string, name?: string}  $customer
     */
    public function initialize(Payment $payment, string $callbackUrl, array $customer = []): PaymentCheckout;

    public function verify(Payment $payment): PaymentVerification;

    public function refund(Payment $payment, float $amount, ?string $reason = null): GatewayRefund;

    /**
     * Return null when the signature is invalid or the event is not one we handle.
     */
    public function handleWebhook(Request $request): ?WebhookPaymentEvent;

    public function testConnection(): bool;
}
