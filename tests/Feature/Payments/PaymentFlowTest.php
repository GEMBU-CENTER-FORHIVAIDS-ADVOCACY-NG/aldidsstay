<?php

namespace Tests\Feature\Payments;

use App\Enums\BookingStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\PaymentWebhookEvent;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PaymentReceived;
use App\Notifications\PaymentRefunded;
use App\Services\Payments\PaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $user;

    private Booking $booking;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['name' => 'Payment Flow Hotel']);
        $this->user = User::factory()->create();
        $this->user->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);

        $roomType = RoomType::factory()->create(['base_price' => 50000]);
        $room = Room::factory()->create(['room_type_id' => $roomType->id]);
        $guest = Guest::factory()->create([
            'email' => 'guest@example.com',
            'full_name' => 'Guest User',
        ]);

        $this->booking = Booking::factory()->create([
            'room_id' => $room->id,
            'guest_id' => $guest->id,
            'user_id' => $this->user->id,
            'total' => 100000,
            'subtotal' => 100000,
            'deposit_paid' => 0,
            'status' => BookingStatus::Pending,
        ]);

        $this->gateway = PaymentGateway::factory()->create([
            'team_id' => $this->hotel->id,
            'provider' => PaymentProvider::Paystack,
            'mode' => PaymentMode::Test,
            'is_enabled' => true,
            'is_default' => true,
            'public_key' => 'pk_test_public1234',
            'secret_key' => 'sk_test_secret123456',
            'webhook_secret' => 'whsec_webhooksecret1234',
        ]);

        app(PaymentSettings::class)->clearCache($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_signed_checkout_initializes_a_server_priced_full_payment(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.example/pay',
                    'reference' => 'PSK-INITIAL-1',
                ],
            ]),
        ]);

        $url = URL::temporarySignedRoute(
            'public.payments.booking.initialize',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $this->booking->reference],
        );

        $this->post($url, [
            'provider' => 'paystack',
            'payment_type' => 'deposit',
        ])->assertRedirect('https://checkout.example/pay');

        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'payable_type' => $this->booking->getMorphClass(),
            'payable_id' => $this->booking->id,
            'amount' => 100000,
            'status' => PaymentStatus::Pending->value,
            'gateway_reference' => 'PSK-INITIAL-1',
        ]);

        Http::assertSent(function (HttpRequest $request): bool {
            $data = $request->data();

            return str_contains($request->url(), 'transaction/initialize')
                && data_get($data, 'amount') === 10000000
                && data_get($data, 'email') === 'guest@example.com';
        });
    }

    public function test_callback_verifies_with_gateway_before_confirming_booking(): void
    {
        $payment = $this->payment('PAY-CALLBACK-1', 'PSK-CALLBACK-1');

        Http::fake([
            'api.paystack.co/transaction/verify/PSK-CALLBACK-1' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'PSK-CALLBACK-1',
                    'amount' => 3000000,
                    'currency' => 'NGN',
                ],
            ]),
        ]);

        $url = URL::temporarySignedRoute(
            'public.payments.callback',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'payment' => $payment->reference],
        );

        // Paystack appends its own parameters when redirecting back; the
        // signed URL must still validate with them present.
        $url .= '&reference=PSK-CALLBACK-1&trxref=PSK-CALLBACK-1';

        $this->get($url)->assertRedirect();

        $this->assertSame(PaymentStatus::Successful, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);

        $this->booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $this->booking->status);
        $this->assertEquals(30000, $this->booking->deposit_paid);

        Notification::assertSentTo($this->user, PaymentReceived::class);
    }

    public function test_legacy_deposit_request_charges_full_outstanding_balance(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.example/pay',
                    'reference' => 'PSK-INITIAL-2',
                ],
            ]),
        ]);

        // 10,000 of the 100,000 total already paid; a legacy "deposit"
        // request must still charge the full 90,000 outstanding balance.
        $this->booking->update(['deposit_paid' => 10000, 'status' => BookingStatus::Confirmed]);

        $url = URL::temporarySignedRoute(
            'public.payments.booking.initialize',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $this->booking->reference],
        );

        $this->post($url, [
            'provider' => 'paystack',
            'payment_type' => 'deposit',
        ])->assertRedirect('https://checkout.example/pay');

        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'payable_id' => $this->booking->id,
            'amount' => 90000,
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_confirmation_offers_full_outstanding_amount(): void
    {
        $url = URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $this->booking->reference],
        );

        // Unpaid booking: the full total is due via Paystack.
        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/confirmation')
                ->where('booking.total', 100000)
                ->where('booking.outstanding', 100000)
                ->where('payment.type', 'full')
                ->where('payment.amount', 100000));

        // Partially paid booking: only the remaining balance is due.
        $this->booking->update(['deposit_paid' => 30000, 'status' => BookingStatus::Confirmed]);

        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/booking/confirmation')
                ->where('booking.total', 100000)
                ->where('booking.outstanding', 70000)
                ->where('payment.type', 'full')
                ->where('payment.amount', 70000));
    }

    public function test_gateway_initialize_failure_surfaces_as_payment_error(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => false,
                'message' => '"email" must be a valid email',
            ], 400),
        ]);

        $url = URL::temporarySignedRoute(
            'public.payments.booking.initialize',
            now()->addHour(),
            ['hotel' => $this->hotel->slug, 'booking' => $this->booking->reference],
        );

        $this->from($url)
            ->post($url, [
                'provider' => 'paystack',
                'payment_type' => 'full',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'payment' => 'Paystack initialization failed: "email" must be a valid email',
            ]);

        $this->assertDatabaseHas('payments', [
            'team_id' => $this->hotel->id,
            'payable_id' => $this->booking->id,
            'status' => PaymentStatus::Failed->value,
        ]);
    }

    public function test_valid_webhook_settles_payment_once(): void
    {
        $payment = $this->payment('PAY-WEBHOOK-1', 'PSK-WEBHOOK-1');
        $payload = $this->webhookPayload('PSK-WEBHOOK-1', 3000000);

        $this->postWebhook($payload)->assertOk();

        $this->assertSame(PaymentStatus::Successful, $payment->fresh()->status);
        $this->assertEquals(30000, $this->booking->fresh()->deposit_paid);
        $this->assertSame(BookingStatus::Confirmed, $this->booking->fresh()->status);
        $this->assertSame(1, PaymentWebhookEvent::count());

        $this->postWebhook($payload)->assertOk();

        $this->assertEquals(30000, $this->booking->fresh()->deposit_paid);
        $this->assertSame(1, PaymentWebhookEvent::count());
        Notification::assertSentTo($this->user, PaymentReceived::class, 1);
    }

    public function test_invalid_webhook_signature_is_rejected(): void
    {
        $payment = $this->payment('PAY-WEBHOOK-2', 'PSK-WEBHOOK-2');
        $payload = $this->webhookPayload('PSK-WEBHOOK-2', 3000000);
        $content = json_encode($payload);

        $this->call(
            'POST',
            route('webhooks.paystack', $this->hotel->slug),
            [],
            [],
            [],
            [
                'HTTP_X-PAYSTACK-SIGNATURE' => 'not-the-right-signature',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $content,
        )->assertUnauthorized();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertEquals(0, $this->booking->fresh()->deposit_paid);
    }

    public function test_webhook_amount_mismatch_does_not_mark_payment_paid(): void
    {
        $payment = $this->payment('PAY-WEBHOOK-3', 'PSK-WEBHOOK-3');

        $this->postWebhook($this->webhookPayload('PSK-WEBHOOK-3', 4000000))->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $event = PaymentWebhookEvent::firstOrFail();
        $this->assertStringContainsString('Amount mismatch', (string) $event->error);
    }

    public function test_admin_can_view_hotel_payments(): void
    {
        $payment = $this->payment('PAY-ADMIN-1', 'PSK-ADMIN-1', PaymentStatus::Successful);

        $this->actingAs($this->user)
            ->get(route('admin.payments.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/payments/index')
                ->has('payments.data', 1)
                ->where('payments.data.0.reference', $payment->reference)
                ->where('summary.collected', 30000));
    }

    public function test_admin_can_issue_a_partial_refund(): void
    {
        $payment = $this->payment('PAY-REFUND-1', 'PSK-REFUND-1', PaymentStatus::Successful);
        $this->booking->update(['deposit_paid' => 30000]);

        Http::fake([
            'api.paystack.co/refund' => Http::response([
                'status' => true,
                'data' => ['id' => 'REFUND-1'],
            ]),
        ]);

        $this->actingAs($this->user)
            ->post(route('admin.payments.refund', [$this->hotel->slug, $payment->reference]), [
                'amount' => 10000,
                'reason' => 'Guest cancelled a night.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('refunds', [
            'team_id' => $this->hotel->id,
            'payment_id' => $payment->id,
            'amount' => 10000,
            'status' => RefundStatus::Completed->value,
            'gateway_reference' => 'REFUND-1',
        ]);

        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->fresh()->status);
        $this->assertEquals(20000, $this->booking->fresh()->deposit_paid);
        Notification::assertSentTo($this->user, PaymentRefunded::class);
    }

    public function test_receptionist_cannot_issue_refunds(): void
    {
        $payment = $this->payment('PAY-REFUND-2', 'PSK-REFUND-2');
        $receptionist = User::factory()->create();
        $receptionist->teams()->attach($this->hotel, ['role' => TeamRole::Receptionist->value]);

        $this->actingAs($receptionist)
            ->post(route('admin.payments.refund', [$this->hotel->slug, $payment->reference]), [
                'amount' => 10000,
                'reason' => 'Not authorised.',
            ])
            ->assertForbidden();
    }

    private function payment(
        string $reference,
        string $gatewayReference,
        ?PaymentStatus $status = null,
    ): Payment {
        $status ??= PaymentStatus::Pending;

        return Payment::factory()->create([
            'team_id' => $this->hotel->id,
            'reference' => $reference,
            'payable_type' => $this->booking->getMorphClass(),
            'payable_id' => $this->booking->id,
            'payment_gateway_id' => $this->gateway->id,
            'provider' => PaymentProvider::Paystack,
            'gateway_reference' => $gatewayReference,
            'amount' => 30000,
            'currency' => 'NGN',
            'status' => $status,
            'paid_at' => $status->isSuccessful() ? now() : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function webhookPayload(string $reference, int $amount): array
    {
        return [
            'event' => 'charge.success',
            'data' => [
                'reference' => $reference,
                'status' => 'success',
                'amount' => $amount,
                'currency' => 'NGN',
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function postWebhook(array $payload): TestResponse
    {
        $content = json_encode($payload);
        $signature = hash_hmac('sha512', $content, 'whsec_webhooksecret1234');

        return $this->call(
            'POST',
            route('webhooks.paystack', $this->hotel->slug),
            [],
            [],
            [],
            [
                'HTTP_X-PAYSTACK-SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $content,
        );
    }
}
