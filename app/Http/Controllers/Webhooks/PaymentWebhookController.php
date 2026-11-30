<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\PaymentProvider;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hotel-specific, CSRF-exempt provider callbacks. The URL's hotel slug selects
 * the credentials used to verify the signature and apply the payment.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentSettings $settings,
        private readonly PaymentManager $manager,
        private readonly PaymentService $payments,
    ) {}

    public function paystack(Request $request, string $hotel): JsonResponse
    {
        return $this->handle($request, $hotel, PaymentProvider::Paystack);
    }

    public function flutterwave(Request $request, string $hotel): JsonResponse
    {
        return $this->handle($request, $hotel, PaymentProvider::Flutterwave);
    }

    private function handle(Request $request, string $hotel, PaymentProvider $providerEnum): JsonResponse
    {
        $hotelModel = Team::where('slug', $hotel)->firstOrFail();
        hotelContext()->set($hotelModel);

        $gateway = $this->manager->driver($this->settings->activeConfig($hotelModel, $providerEnum));
        $event = $gateway->handleWebhook($request);

        if ($event === null) {
            $this->payments->recordInvalidWebhook(
                $hotelModel,
                $providerEnum,
                hash('sha256', $request->getContent()),
                $request->all(),
            );

            return response()->json(['message' => 'Invalid webhook.'], 401);
        }

        $this->payments->handleWebhook($hotelModel, $providerEnum, $event);

        return response()->json(['received' => true]);
    }
}
