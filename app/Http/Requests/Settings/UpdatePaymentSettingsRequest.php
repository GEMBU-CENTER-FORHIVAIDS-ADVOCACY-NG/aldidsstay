<?php

namespace App\Http\Requests\Settings;

use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Models\Team;
use App\Services\Payments\PaymentSettings;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $team = $this->route('team');

        if ($user === null || ! $team instanceof Team) {
            return false;
        }

        return $user->isSuperAdmin() || $user->hasTeamPermission($team, TeamPermission::ManageGateways);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'size:3'],
            'min_amount' => ['required', 'numeric', 'min:100', 'max:10000000'],
            'deposit_percent' => ['required', 'numeric', 'min:1', 'max:100'],

            'gateways' => ['sometimes', 'array'],
            'gateways.paystack' => ['sometimes', 'array'],
            'gateways.paystack.mode' => ['required_with:gateways.paystack', Rule::enum(PaymentMode::class)],
            'gateways.paystack.is_enabled' => ['required_with:gateways.paystack', 'boolean'],
            'gateways.paystack.is_default' => ['required_with:gateways.paystack', 'boolean'],
            'gateways.paystack.public_key' => ['nullable', 'string', 'max:255', $this->prefix('pk_', 'Paystack public key must start with pk_.')],
            'gateways.paystack.secret_key' => ['nullable', 'string', 'max:255', $this->prefix('sk_', 'Paystack secret key must start with sk_.')],
            'gateways.paystack.webhook_secret' => ['nullable', 'string', 'max:255'],

            'gateways.flutterwave' => ['sometimes', 'array'],
            'gateways.flutterwave.mode' => ['required_with:gateways.flutterwave', Rule::enum(PaymentMode::class)],
            'gateways.flutterwave.is_enabled' => ['required_with:gateways.flutterwave', 'boolean'],
            'gateways.flutterwave.is_default' => ['required_with:gateways.flutterwave', 'boolean'],
            'gateways.flutterwave.public_key' => ['nullable', 'string', 'max:255', $this->prefix('FLWPUBK', 'Flutterwave public key must start with FLWPUBK.')],
            'gateways.flutterwave.secret_key' => ['nullable', 'string', 'max:255', $this->prefix('FLWSECK', 'Flutterwave secret key must start with FLWSECK.')],
            'gateways.flutterwave.webhook_secret' => ['nullable', 'string', 'max:255'],
            'gateways.flutterwave.encryption_key' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (filled($this->input('currency'))) {
            $this->merge(['currency' => strtoupper((string) $this->input('currency'))]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $team = $this->route('team');

            if (! $team instanceof Team) {
                return;
            }

            $settings = app(PaymentSettings::class);

            foreach ([PaymentProvider::Paystack, PaymentProvider::Flutterwave] as $provider) {
                $values = $this->input('gateways.'.$provider->value, []);

                if (! is_array($values) || ! ($values['is_enabled'] ?? false)) {
                    continue;
                }

                $mode = PaymentMode::tryFrom($values['mode'] ?? PaymentMode::Test->value) ?? PaymentMode::Test;
                $config = $settings->config($team, $provider, $mode);

                $hasPublicKey = filled($values['public_key'] ?? null) || filled($config->publicKey);
                $hasSecretKey = filled($values['secret_key'] ?? null) || filled($config->secretKey);
                $hasWebhookSecret = filled($values['webhook_secret'] ?? null) || filled($config->webhookSecret);

                // Test mode: the secret key alone is enough (hosted checkout
                // is initialized server-side with it). Live mode requires
                // the full credential set.
                $incomplete = ! $hasSecretKey
                    || ($mode === PaymentMode::Live && (! $hasPublicKey || ! $hasWebhookSecret));

                if ($incomplete) {
                    $validator->errors()->add(
                        'gateways.'.$provider->value.'.is_enabled',
                        $provider->label().' cannot be enabled until all credentials are saved.',
                    );
                }
            }
        });
    }

    private function prefix(string $prefix, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($prefix, $message): void {
            if (filled($value) && ! str_starts_with((string) $value, $prefix)) {
                $fail($message);
            }
        };
    }
}
