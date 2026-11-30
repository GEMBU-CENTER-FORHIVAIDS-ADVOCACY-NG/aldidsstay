<?php

namespace App\Data;

final readonly class GatewayRefund
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public bool $successful,
        public ?string $gatewayReference,
        public array $raw = [],
    ) {}
}
