<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayDriver;
use App\Data\PaymentGatewayConfig;
use App\Enums\PaymentProvider;
use App\Exceptions\PaymentGatewayException;
use App\Models\Team;

/**
 * Creates the right driver with credentials resolved for the current hotel.
 */
class PaymentManager
{
    public function __construct(private readonly PaymentSettings $settings) {}

    public function gateway(
        PaymentProvider $provider,
        ?Team $hotel = null,
        bool $requireEnabled = true,
    ): PaymentGatewayDriver {
        $hotel ??= currentHotel();

        if ($hotel === null) {
            throw new PaymentGatewayException('No hotel is active for this payment.');
        }

        if (! $provider->isOnline()) {
            throw new PaymentGatewayException($provider->label().' is not an online gateway.');
        }

        $config = $requireEnabled
            ? $this->settings->activeConfig($hotel, $provider)
            : $this->settings->config($hotel, $provider, $this->settings->activeConfig($hotel, $provider)->mode);

        if ($requireEnabled && (! $config->isEnabled || ! $config->hasCredentials())) {
            throw new PaymentGatewayException($provider->label().' is not available for this hotel.');
        }

        return $this->driver($config);
    }

    public function driver(PaymentGatewayConfig $config): PaymentGatewayDriver
    {
        return match ($config->provider) {
            PaymentProvider::Paystack => new PaystackGateway($config),
            PaymentProvider::Flutterwave => new FlutterwaveGateway($config),
            default => throw new PaymentGatewayException('Unsupported online gateway.'),
        };
    }
}
