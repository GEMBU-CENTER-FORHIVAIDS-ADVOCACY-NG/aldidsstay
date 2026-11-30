<?php

namespace App\Data;

/**
 * A provider-independent webhook event normalised by a gateway driver.
 */
final readonly class WebhookPaymentEvent
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $eventId,
        public string $paymentReference,
        public bool $successful,
        public ?float $amount,
        public ?string $currency,
        public string $status,
        public array $raw = [],
    ) {}
}
