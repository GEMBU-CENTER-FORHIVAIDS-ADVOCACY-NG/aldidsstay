<?php

namespace Tests\Feature\Payments;

use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\TeamRole;
use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Payments\PaymentSettings;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['name' => 'Payments Hotel']);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_owner_can_open_payment_settings(): void
    {
        $this->actingAs($this->owner)
            ->get(route('settings.payments.edit', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/payments')
                ->where('team.slug', $this->hotel->slug)
                ->where('gateways.paystack.modes.test.configured', false));
    }

    public function test_payment_rules_can_be_saved_without_a_gateway_payload(): void
    {
        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1500,
                'deposit_percent' => 35,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        hotelContext()->set($this->hotel);

        $this->assertSame(1500.0, (float) Setting::get('payments.min_amount'));
        $this->assertSame(35.0, (float) Setting::get('payments.deposit_percent'));
    }

    public function test_receptionists_cannot_manage_payment_keys(): void
    {
        $receptionist = User::factory()->create();
        $receptionist->teams()->attach($this->hotel, ['role' => TeamRole::Receptionist->value]);

        $this->actingAs($receptionist)
            ->get(route('settings.payments.edit', $this->hotel->slug))
            ->assertForbidden();

        $this->actingAs($receptionist)
            ->put(route('settings.payments.update', $this->hotel->slug), [])
            ->assertForbidden();
    }

    public function test_secret_keys_are_encrypted_masked_and_audited(): void
    {
        $response = $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 2000,
                'deposit_percent' => 40,
                'gateways' => [
                    'paystack' => [
                        'mode' => 'test',
                        'is_enabled' => true,
                        'is_default' => true,
                        'public_key' => 'pk_test_abcdef123456',
                        'secret_key' => 'sk_test_supersecret1234',
                        'webhook_secret' => 'whsec_secretvalue1234',
                    ],
                ],
            ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $row = PaymentGateway::withoutHotelScope()
            ->where('team_id', $this->hotel->id)
            ->where('provider', 'paystack')
            ->where('mode', 'test')
            ->firstOrFail();

        $this->assertSame('sk_test_supersecret1234', $row->secret_key);
        $this->assertSame('whsec_secretvalue1234', $row->webhook_secret);
        $this->assertTrue((bool) $row->is_enabled);
        $this->assertTrue((bool) $row->is_default);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $this->hotel->id,
            'action' => 'payments.settings.updated',
        ]);

        $page = $this->actingAs($this->owner)
            ->get(route('settings.payments.edit', $this->hotel->slug));

        $page->assertOk()
            ->assertDontSee('sk_test_supersecret1234')
            ->assertDontSee('whsec_secretvalue1234')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('gateways.paystack.modes.test.configured', true)
                ->where('gateways.paystack.modes.test.secretMasked', fn ($value) => str_starts_with($value, 'sk_test_') && str_contains($value, '••••'))
                ->where('gateways.paystack.modes.test.webhookSecretMasked', fn ($value) => str_contains($value, '••••'))
                ->where('depositPercent', 40));
    }

    public function test_test_mode_gateway_can_be_enabled_with_secret_key_only(): void
    {
        // Paystack test setup often starts from the secret key alone;
        // hosted checkout is initialized server-side with it.
        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1000,
                'deposit_percent' => 30,
                'gateways' => [
                    'paystack' => [
                        'mode' => 'test',
                        'is_enabled' => true,
                        'is_default' => true,
                        'secret_key' => 'sk_test_abcdef123456',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payment_gateways', [
            'team_id' => $this->hotel->id,
            'provider' => 'paystack',
            'mode' => 'test',
            'is_enabled' => true,
            'is_default' => true,
        ]);

        $settings = app(PaymentSettings::class);
        $settings->clearCache($this->hotel);

        $config = $settings->config($this->hotel, PaymentProvider::Paystack, PaymentMode::Test);
        $this->assertTrue($config->hasCredentials());
        $this->assertNotNull($settings->default($this->hotel));
    }

    public function test_live_gateway_cannot_be_enabled_without_complete_credentials(): void
    {
        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1000,
                'deposit_percent' => 30,
                'gateways' => [
                    'paystack' => [
                        'mode' => 'live',
                        'is_enabled' => true,
                        'is_default' => false,
                        'public_key' => 'pk_live_abcdef',
                        'secret_key' => 'sk_live_abcdef',
                    ],
                ],
            ])
            ->assertSessionHasErrors('gateways.paystack.is_enabled');

        $this->assertDatabaseMissing('payment_gateways', [
            'team_id' => $this->hotel->id,
            'provider' => 'paystack',
            'mode' => 'live',
        ]);
    }

    public function test_key_prefixes_are_validated(): void
    {
        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1000,
                'deposit_percent' => 30,
                'gateways' => [
                    'flutterwave' => [
                        'mode' => 'test',
                        'is_enabled' => false,
                        'is_default' => false,
                        'public_key' => 'pk_test_wrongprefix',
                        'secret_key' => 'sk_test_wrongprefix',
                    ],
                ],
            ])
            ->assertSessionHasErrors([
                'gateways.flutterwave.public_key',
                'gateways.flutterwave.secret_key',
            ]);
    }

    public function test_gateway_settings_are_scoped_to_their_hotel(): void
    {
        $otherHotel = Team::factory()->create(['name' => 'Other Hotel']);
        $this->owner->teams()->attach($otherHotel, ['role' => TeamRole::Owner->value]);

        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1000,
                'deposit_percent' => 30,
                'gateways' => [
                    'paystack' => [
                        'mode' => 'live',
                        'is_enabled' => true,
                        'is_default' => true,
                        'public_key' => 'pk_live_hotelone',
                        'secret_key' => 'sk_live_hotelone1234',
                        'webhook_secret' => 'whsec_hotelone1234',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('payment_gateways', [
            'team_id' => $otherHotel->id,
            'provider' => 'paystack',
        ]);

        $this->actingAs($this->owner)
            ->get(route('settings.payments.edit', $otherHotel->slug))
            ->assertInertia(fn (Assert $page) => $page
                ->where('gateways.paystack.modes.live.configured', false)
                ->where('gateways.paystack.modes.live.secretMasked', null));
    }

    public function test_active_gateway_prefers_live_credentials_and_falls_back_to_test(): void
    {
        $make = fn (PaymentMode $mode, string $suffix, bool $enabled) => PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => $mode,
            'is_enabled' => $enabled,
            'public_key' => 'pk_'.$mode->value.'_'.$suffix,
            'secret_key' => 'sk_'.$mode->value.'_'.$suffix.'123456',
            'webhook_secret' => 'whsec_'.$suffix.'123456',
        ]);

        $test = $make(PaymentMode::Test, 'testrow', true);
        $live = $make(PaymentMode::Live, 'liverow', true);

        $settings = app(PaymentSettings::class);
        $settings->clearCache($this->hotel);

        $active = $settings->activeConfig($this->hotel, PaymentProvider::Paystack);
        $this->assertSame(PaymentMode::Live, $active->mode);
        $this->assertSame($live->id, $active->id);

        $live->update(['is_enabled' => false]);
        $settings->clearCache($this->hotel);

        $active = $settings->activeConfig($this->hotel, PaymentProvider::Paystack);
        $this->assertSame(PaymentMode::Test, $active->mode);
        $this->assertSame($test->id, $active->id);
    }

    public function test_undecryptable_gateway_secrets_degrade_to_not_configured(): void
    {
        $row = PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_abcdef123456',
            'secret_key' => 'sk_test_supersecret1234',
            'webhook_secret' => 'whsec_secretvalue1234',
        ]);

        // Simulate secrets encrypted under a different APP_KEY (rotated key
        // or a database copied from another server).
        $otherKey = new Encrypter(random_bytes(32), 'aes-256-cbc');
        DB::table('payment_gateways')->where('id', $row->id)->update([
            'secret_key' => $otherKey->encrypt('sk_test_supersecret1234'),
            'webhook_secret' => $otherKey->encrypt('whsec_secretvalue1234'),
        ]);

        $settings = app(PaymentSettings::class);
        $settings->clearCache($this->hotel);

        $config = $settings->config($this->hotel, PaymentProvider::Paystack, PaymentMode::Test);
        $this->assertFalse($config->isEnabled);
        $this->assertFalse($config->hasCredentials());
        $this->assertNull($settings->default($this->hotel));

        // The settings presentation (and therefore the settings page) must
        // not throw either — staff need it open to re-enter the keys.
        $presentation = $settings->presentation($this->hotel);
        $this->assertFalse($presentation['paystack']['modes']['test']['configured']);
    }

    public function test_saving_new_keys_succeeds_over_undecryptable_existing_rows(): void
    {
        $otherKey = new Encrypter(random_bytes(32), 'aes-256-cbc');

        foreach ([PaymentProvider::Paystack, PaymentProvider::Flutterwave] as $provider) {
            $row = PaymentGateway::factory()->create([
                'team_id' => $this->hotel->id,
                'provider' => $provider,
                'mode' => PaymentMode::Test,
                'is_enabled' => true,
                'is_default' => $provider === PaymentProvider::Flutterwave,
            ]);

            DB::table('payment_gateways')->where('id', $row->id)->update([
                'secret_key' => $otherKey->encrypt('sk_old_other_key'),
                'webhook_secret' => $otherKey->encrypt('whsec_old_other_key'),
            ]);
        }

        $settings = app(PaymentSettings::class);
        $settings->clearCache($this->hotel);

        // The form submits both gateway sections on every save.
        $this->actingAs($this->owner)
            ->put(route('settings.payments.update', $this->hotel->slug), [
                'currency' => 'NGN',
                'min_amount' => 1000,
                'deposit_percent' => 30,
                'gateways' => [
                    'paystack' => [
                        'mode' => 'test',
                        'is_enabled' => true,
                        'is_default' => true,
                        'secret_key' => 'sk_test_newsecret1234',
                    ],
                    'flutterwave' => [
                        'mode' => 'test',
                        'is_enabled' => false,
                        'is_default' => false,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = PaymentGateway::withoutHotelScope()
            ->where('team_id', $this->hotel->id)
            ->where('provider', 'paystack')
            ->where('mode', 'test')
            ->firstOrFail();

        $this->assertSame('sk_test_newsecret1234', $row->secret_key);
        $this->assertTrue((bool) $row->is_enabled);

        $this->actingAs($this->owner)
            ->get(route('settings.payments.edit', $this->hotel->slug))
            ->assertOk();
    }
}
