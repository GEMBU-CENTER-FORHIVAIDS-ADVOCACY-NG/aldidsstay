<?php

namespace App\Services\Payments;

use App\Data\PaymentGatewayConfig;
use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Models\PaymentGateway;
use App\Models\Team;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Resolves each hotel's gateway credentials from its own encrypted rows, with
 * a platform-wide config fallback for development and staged rollouts.
 */
class PaymentSettings
{
    private const CACHE_MINUTES = 5;

    /**
     * @return array<string, mixed>
     */
    public function presentation(Team $hotel): array
    {
        $result = [];

        foreach (self::onlineProviders() as $provider) {
            $test = $this->config($hotel, $provider, PaymentMode::Test);
            $live = $this->config($hotel, $provider, PaymentMode::Live);

            $result[$provider->value] = [
                'provider' => $provider->value,
                'label' => $provider->label(),
                'webhookUrl' => url('/webhooks/'.$hotel->slug.'/'.$provider->value),
                'activeMode' => $test->isEnabled ? PaymentMode::Test->value : PaymentMode::Live->value,
                'modes' => [
                    PaymentMode::Test->value => $test->present(),
                    PaymentMode::Live->value => $live->present(),
                ],
            ];
        }

        return $result;
    }

    public function config(Team $hotel, PaymentProvider $provider, PaymentMode $mode): PaymentGatewayConfig
    {
        if (! $provider->isOnline()) {
            return new PaymentGatewayConfig(null, $provider, $mode, true, false, null, null, null, null);
        }

        $key = hotelCacheKey('payments:config:'.$provider->value.':'.$mode->value, $hotel);

        $resolve = function () use ($hotel, $provider, $mode): PaymentGatewayConfig {
            $row = PaymentGateway::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->where('provider', $provider->value)
                ->where('mode', $mode->value)
                ->first();

            if ($row !== null) {
                try {
                    return new PaymentGatewayConfig(
                        id: $row->id,
                        provider: $row->provider,
                        mode: $row->mode,
                        isEnabled: (bool) $row->is_enabled,
                        isDefault: (bool) $row->is_default,
                        publicKey: $row->public_key,
                        secretKey: $row->secret_key,
                        webhookSecret: $row->webhook_secret,
                        encryptionKey: $row->encryption_key,
                        extra: $row->extra ?? [],
                    );
                } catch (DecryptException) {
                    // Stored secrets were encrypted under a different APP_KEY
                    // (key rotated, or the DB was copied from another server).
                    // Degrade to "not configured" instead of 500-ing every
                    // page that resolves payment options (confirmation, API).
                    Log::warning('Payment gateway credentials could not be decrypted; re-enter them in Settings → Payments.', [
                        'hotel_id' => $hotel->id,
                        'provider' => $provider->value,
                        'mode' => $mode->value,
                    ]);

                    return new PaymentGatewayConfig(
                        id: $row->id,
                        provider: $row->provider,
                        mode: $row->mode,
                        isEnabled: false,
                        isDefault: false,
                        publicKey: $row->public_key,
                        secretKey: null,
                        webhookSecret: null,
                        encryptionKey: null,
                        extra: $row->extra ?? [],
                    );
                }
            }

            return new PaymentGatewayConfig(
                id: null,
                provider: $provider,
                mode: $mode,
                isEnabled: false,
                isDefault: false,
                publicKey: $this->fallback($provider, 'public_key'),
                secretKey: $this->fallback($provider, 'secret_key'),
                webhookSecret: $this->fallback($provider, 'webhook_secret'),
                encryptionKey: $this->fallback($provider, 'encryption_key'),
            );
        };

        /** @var mixed $config */
        $config = Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), $resolve);

        if (! $config instanceof PaymentGatewayConfig) {
            Cache::forget($key);
            $config = $resolve();
            Cache::put($key, $config, now()->addMinutes(self::CACHE_MINUTES));
        }

        return $config;
    }

    /**
     * Resolve the mode the hotel actually uses for a provider, preferring live.
     */
    public function activeConfig(Team $hotel, PaymentProvider $provider): PaymentGatewayConfig
    {
        foreach ([PaymentMode::Live, PaymentMode::Test] as $mode) {
            $config = $this->config($hotel, $provider, $mode);

            if ($config->isEnabled && $config->hasCredentials()) {
                return $config;
            }
        }

        return $this->config($hotel, $provider, PaymentMode::Test);
    }

    /**
     * @return array<PaymentGatewayConfig>
     */
    public function available(Team $hotel): array
    {
        return collect(self::onlineProviders())
            ->map(fn (PaymentProvider $provider) => $this->activeConfig($hotel, $provider))
            ->filter(fn (PaymentGatewayConfig $config) => $config->isEnabled && $config->hasCredentials())
            ->values()
            ->all();
    }

    public function default(Team $hotel): ?PaymentGatewayConfig
    {
        $available = $this->available($hotel);

        return collect($available)->first(fn (PaymentGatewayConfig $config) => $config->isDefault)
            ?? $available[0]
            ?? null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(Team $hotel, PaymentProvider $provider, array $values): PaymentGatewayConfig
    {
        $mode = PaymentMode::from($values['mode'] ?? PaymentMode::Test->value);
        $isDefault = (bool) ($values['is_default'] ?? false);

        $attributes = [
            'is_enabled' => (bool) ($values['is_enabled'] ?? false),
            'is_default' => $isDefault,
        ];

        foreach (['public_key', 'secret_key', 'webhook_secret', 'encryption_key'] as $field) {
            if (array_key_exists($field, $values) && filled($values[$field])) {
                $attributes[$field] = $values[$field];
            } elseif (array_key_exists($field, $values) && $field === 'public_key') {
                $attributes[$field] = null;
            }
        }

        $existing = PaymentGateway::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('provider', $provider->value)
            ->where('mode', $mode->value)
            ->first();

        if ($existing !== null) {
            // Update the raw row instead of updateOrCreate(): Eloquent's
            // dirty-check decrypts the stored secrets, which throws on rows
            // encrypted under a different APP_KEY and would 500 the save.
            // Secrets being replaced are re-encrypted with the current key;
            // stored secrets that cannot be decrypted and were not replaced
            // are cleared so the row becomes usable again.
            $updates = [
                'is_enabled' => $attributes['is_enabled'],
                'is_default' => $attributes['is_default'],
                'updated_at' => now(),
            ];

            if (array_key_exists('public_key', $attributes)) {
                $updates['public_key'] = $attributes['public_key'];
            }

            foreach (['secret_key', 'webhook_secret', 'encryption_key'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $updates[$field] = Crypt::encryptString($attributes[$field]);
                } elseif ($this->isUndecryptable($existing, $field)) {
                    $updates[$field] = null;
                }
            }

            DB::table('payment_gateways')->where('id', $existing->id)->update($updates);
            $rowId = $existing->id;
        } else {
            $row = PaymentGateway::withoutHotelScope()->create([
                'team_id' => $hotel->id,
                'provider' => $provider->value,
                'mode' => $mode->value,
                ...$attributes,
            ]);
            $rowId = $row->id;
        }

        if ($isDefault) {
            PaymentGateway::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->whereKeyNot($rowId)
                ->update(['is_default' => false]);
        }

        foreach ([PaymentMode::Test, PaymentMode::Live] as $modeToClear) {
            Cache::forget(hotelCacheKey('payments:config:'.$provider->value.':'.$modeToClear->value, $hotel));
        }

        return $this->config($hotel, $provider, $mode);
    }

    private function isUndecryptable(PaymentGateway $row, string $field): bool
    {
        $raw = $row->getRawOriginal($field);

        if (! filled($raw)) {
            return false;
        }

        try {
            Crypt::decryptString($raw);

            return false;
        } catch (DecryptException) {
            return true;
        }
    }

    /**
     * Used by the settings form to decide whether a gateway can be enabled.
     */
    public function hasStoredSecrets(Team $hotel, PaymentProvider $provider, PaymentMode $mode): bool
    {
        $row = PaymentGateway::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('provider', $provider->value)
            ->where('mode', $mode->value)
            ->first();

        return $row !== null && filled($row->secret_key)
            && ($mode === PaymentMode::Test || (filled($row->public_key) && filled($row->webhook_secret)));
    }

    public function clearCache(Team $hotel): void
    {
        foreach (self::onlineProviders() as $provider) {
            foreach (PaymentMode::cases() as $mode) {
                Cache::forget(hotelCacheKey('payments:config:'.$provider->value.':'.$mode->value, $hotel));
            }
        }
    }

    private function fallback(PaymentProvider $provider, string $key): ?string
    {
        $value = config('services.'.$provider->value.'.'.$key);

        return filled($value) ? (string) $value : null;
    }

    /**
     * @return array<PaymentProvider>
     */
    private static function onlineProviders(): array
    {
        return [PaymentProvider::Paystack, PaymentProvider::Flutterwave];
    }
}
