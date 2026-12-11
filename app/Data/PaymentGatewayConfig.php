<?php

namespace App\Data;

use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;

/**
 * A resolved, hotel-owned gateway configuration. Secrets are only ever used
 * server-side; present() builds the safe, masked version for the frontend.
 */
final readonly class PaymentGatewayConfig
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public ?int $id,
        public PaymentProvider $provider,
        public PaymentMode $mode,
        public bool $isEnabled,
        public bool $isDefault,
        public ?string $publicKey,
        public ?string $secretKey,
        public ?string $webhookSecret,
        public ?string $encryptionKey,
        public array $extra = [],
    ) {}

    public function hasCredentials(): bool
    {
        if (! filled($this->secretKey)) {
            return false;
        }

        // Server-side hosted checkout only needs the secret key, so Test
        // mode works with the secret key alone (Paystack issues a test
        // secret key without requiring the public key / webhook secret
        // up front). Live mode stays strict: public key and webhook
        // secret are required before real payments can be taken.
        if ($this->mode === PaymentMode::Test) {
            return true;
        }

        return filled($this->publicKey) && filled($this->webhookSecret);
    }

    public function hasWebhookSecret(): bool
    {
        return filled($this->webhookSecret);
    }

    public function maskedSecret(): ?string
    {
        return self::mask($this->secretKey);
    }

    public function maskedWebhookSecret(): ?string
    {
        return self::mask($this->webhookSecret);
    }

    private static function mask(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        if (strlen($value) <= 8) {
            return str_repeat('•', strlen($value));
        }

        return substr($value, 0, min(8, strlen($value) - 8))
            .str_repeat('•', 8)
            .substr($value, -4);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'provider' => $this->provider->value,
            'label' => $this->provider->label(),
            'mode' => $this->mode->value,
            'isEnabled' => $this->isEnabled,
            'isDefault' => $this->isDefault,
            'publicKey' => $this->publicKey,
            'secretMasked' => $this->maskedSecret(),
            'webhookSecretMasked' => $this->maskedWebhookSecret(),
            'configured' => $this->hasCredentials(),
        ];
    }
}
