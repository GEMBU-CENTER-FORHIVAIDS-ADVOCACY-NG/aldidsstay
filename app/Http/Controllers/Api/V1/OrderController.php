<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Team;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OrderConfirmed;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    use ResolvesApiHotel;

    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly PaymentSettings $gateways,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'restaurant_table_id' => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($q) => $q->where('team_id', $hotel->id)->where('is_active', true))],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'tip' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(['pay_at_hotel', PaymentProvider::Paystack->value, PaymentProvider::Flutterwave->value])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', Rule::exists('menu_items', 'id')
                ->where(fn ($q) => $q->where('team_id', $hotel->id)->where('is_available', true))],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $type = OrderType::from($data['type']);

        if ($type === OrderType::DineIn && empty($data['restaurant_table_id'])) {
            throw ValidationException::withMessages(['restaurant_table_id' => 'Choose a table for dine-in orders.']);
        }

        $booking = null;

        if ($type === OrderType::RoomService) {
            abort_unless(! empty($data['booking_reference']), 422, 'Enter your booking reference for room service.');

            $booking = Booking::query()
                ->with('guest')
                ->where('reference', $data['booking_reference'])
                ->where('status', BookingStatus::CheckedIn)
                ->first();

            abort_unless($booking !== null, 422, 'We could not find a checked-in booking with that reference.');

            $email = strtolower((string) ($data['contact_email'] ?? ''));
            abort_unless(
                $email !== '' && $email === strtolower((string) ($booking->guest?->email ?? $booking->user?->email ?? '')),
                403,
                'The contact email must match the booking.',
            );
        }

        $guest = $this->resolveGuest($hotel, $data['contact_name'], $data['contact_phone'], $data['contact_email'] ?? null);

        $order = $this->orders->create([
            'type' => $type->value,
            'channel' => OrderChannel::Online->value,
            'restaurant_table_id' => $data['restaurant_table_id'] ?? null,
            'guest_id' => $guest?->id,
            'user_id' => null,
            'booking_id' => $booking?->id,
            'notes' => $data['notes'] ?? null,
            'discount' => 0,
            'tip' => $data['tip'] ?? 0,
            'items' => $data['items'],
        ], null);

        $order->loadMissing(['guest', 'hotel', 'items.menuItem', 'table']);

        $recipient = filled($data['contact_email'] ?? null)
            ? Notification::route('mail', $data['contact_email'])
            : null;

        $paymentNote = null;
        $checkoutUrl = null;

        if (in_array($data['payment_method'], [PaymentProvider::Paystack->value, PaymentProvider::Flutterwave->value], true)) {
            $provider = PaymentProvider::from($data['payment_method']);
            $paymentNote = 'Complete your online payment to confirm this order.';

            if ($recipient !== null) {
                $recipient->notify(new OrderConfirmed($order, $paymentNote));
            }
            $this->notifyStaff($hotel, $order);

            try {
                $payment = $this->payments->createOrderPayment($order, $provider, (float) $order->total, null);
                $callbackUrl = URL::temporarySignedRoute(
                    'public.payments.callback',
                    now()->addHours(6),
                    ['hotel' => $hotel->slug, 'payment' => $payment->reference],
                );
                $checkout = $this->payments->initialize($payment, $callbackUrl, [
                    'email' => $data['contact_email'] ?? $guest?->email,
                    'name' => $data['contact_name'],
                ]);
                $checkoutUrl = $checkout->checkoutUrl;
            } catch (PaymentGatewayException $exception) {
                throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
            }
        } else {
            if ($type === OrderType::RoomService && $booking !== null) {
                $this->orders->takePayment($order, [
                    'method' => 'room',
                    'amount' => (float) $order->total,
                    'booking_id' => $booking->id,
                ], null);
                $paymentNote = 'Charged to your room folio.';
            }

            if ($recipient !== null) {
                $recipient->notify(new OrderConfirmed($order, $paymentNote));
            }
            $this->notifyStaff($hotel, $order);
        }

        return response()->json([
            'data' => $this->orderData($order->fresh()->loadMissing(['items.menuItem', 'table'])),
            'payment' => $checkoutUrl !== null ? ['checkout_url' => $checkoutUrl] : null,
        ], 201);
    }

    public function show(Request $request, string $hotelSlug, string $orderNumber): JsonResponse
    {
        $this->hotel();
        $order = $this->findOrder($orderNumber);

        abort_unless($this->emailMatchesOrder($order, $request->string('email')->toString() ?: null), 404, 'Order not found.');

        return response()->json([
            'data' => array_merge($this->orderData($order), [
                'payments' => $order->onlinePayments->map(fn ($payment) => [
                    'provider' => $payment->provider?->value,
                    'status' => $payment->status?->value,
                    'amount' => (float) $payment->amount,
                    'reference' => $payment->reference,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ])->values()->all(),
            ]),
            'payment_options' => $order->outstandingAmount() > 0.01 && $order->status !== OrderStatus::Cancelled ? [
                'providers' => collect($this->gateways->available($this->hotel()))
                    ->map(fn ($config) => ['value' => $config->provider->value, 'label' => $config->provider->label()])
                    ->values()->all(),
                'initialize_url' => url('/api/v1/hotels/'.$hotelSlug.'/orders/'.$order->order_number.'/pay-initialize'),
            ] : null,
        ]);
    }

    public function payInitialize(Request $request, string $hotelSlug, string $orderNumber): JsonResponse
    {
        $hotel = $this->hotel();
        $order = $this->findOrder($orderNumber);

        abort_unless($this->emailMatchesOrder($order, $request->input('email')), 404, 'Order not found.');
        abort_if($order->status === OrderStatus::Cancelled, 422, 'This order cannot be paid.');
        abort_if($order->outstandingAmount() <= 0.01, 422, 'This order is fully paid.');

        $validated = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        $provider = PaymentProvider::from($validated['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        try {
            $payment = $this->payments->createOrderPayment($order, $provider, $order->outstandingAmount(), null);
            $callbackUrl = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotel->slug, 'payment' => $payment->reference],
            );
            $checkout = $this->payments->initialize($payment, $callbackUrl, [
                'email' => $order->guest?->email ?? $order->user?->email,
                'name' => $order->guest?->full_name ?? $order->user?->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => [
                'checkout_url' => $checkout->checkoutUrl,
                'payment_reference' => $payment->reference,
                'provider' => $provider->value,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
            ],
        ]);
    }

    private function findOrder(string $orderNumber): Order
    {
        return Order::query()
            ->with(['items.menuItem', 'table', 'guest', 'user', 'onlinePayments'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();
    }

    private function resolveGuest(Team $hotel, string $name, string $phone, ?string $email): ?Guest
    {
        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } else {
            $query->where('phone', $phone);
        }

        $guest = $query->first();

        if ($guest !== null) {
            $guest->update(array_filter([
                'full_name' => $name,
                'phone' => $phone,
            ]));

            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'full_name' => $name,
            'phone' => $phone,
            'email' => $email,
        ]);
    }

    private function notifyStaff(Team $hotel, Order $order): void
    {
        $staff = $hotel->members()
            ->get()
            ->filter(fn ($member) => $member->hasTeamPermission($hotel, TeamPermission::TakeOrders)
                || $member->hasTeamPermission($hotel, TeamPermission::PrepareOrders))
            ->values();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new NewOrderForStaff($order));
        }
    }
}
