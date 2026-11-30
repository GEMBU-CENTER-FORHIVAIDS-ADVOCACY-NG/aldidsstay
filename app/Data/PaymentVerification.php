<?php

namespace App\Data;

final readonly class PaymentVerification
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public bool $successful,
        public ?string $gatewayReference,
        public ?float $amount,
        public ?string $currency,
        public string $status,
        public array $raw = [],
    ) {}
}
