<?php

namespace App\Data;

final readonly class PaymentCheckout
{
    public function __construct(
        public string $checkoutUrl,
        public string $gatewayReference,
    ) {}
}
