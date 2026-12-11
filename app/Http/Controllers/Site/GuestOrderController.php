<?php

namespace App\Http\Controllers\Site;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\Team;
use App\Models\User;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OrderConfirmed;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class GuestOrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly PaymentSettings $gateways,
        private readonly WalletService $wallets,
        private readonly WalletSettings $walletSettings,
    ) {}

    public function checkout(Request $request): Response
    {
        $hotel = $this->hotel();
        $user = $request->user();

        $wallet = null;
        $walletBalance = 0.0;

        if ($user !== null && $this->walletSettings->enabled($hotel)) {
            $walletModel = $this->wallets->walletForUser($hotel, $user);
            $wallet = $walletModel->isActive() ? $walletModel : null;
            $walletBalance = (float) $walletModel->balance;
        }

        return Inertia::render('public/order/checkout', [
            'tables' => RestaurantTable::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'capacity', 'location'])
                ->map(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'location' => $table->location,
                ])->values()->all(),
            'providers' => collect($this->gateways->available($hotel))
                ->map(fn ($config) => [
                    'value' => $config->provider->value,
                    'label' => $config->provider->label(),
                ])->values()->all(),
            'walletEnabled' => $wallet !== null,
            'walletBalance' => $walletBalance,
            'checkedInBookings' => $user === null ? [] : Booking::query()
                ->with(['room'])
                ->where('user_id', $user->id)
                ->where('status', BookingStatus::CheckedIn)
                ->get()
                ->map(fn (Booking $booking) => [
                    'reference' => $booking->reference,
                    'roomNumber' => $booking->room?->number ?? 'Room',
                ])->values()->all(),
            'prefill' => [
                'name' => $user?->name ?? '',
                'email' => $user?->email ?? '',
                'phone' => $user?->phone ?? '',
            ],
        ]);
    }

    public function store(Request $request): BaseResponse
    {
        $hotel = $this->hotel();
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'restaurant_table_id' => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($query) => $query->where('team_id', $hotel->id)->where('is_active', true))],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'contact_name' => ['required_without_all:user_name,email', 'string', 'max:150'],
            'contact_phone' => ['string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'tip' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(['pay_at_hotel', 'wallet', PaymentProvider::Paystack->value, PaymentProvider::Flutterwave->value])],
            'wallet_amount' => ['nullable', 'numeric', 'min:0.01'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', Rule::exists('menu_items', 'id')
                ->where(fn ($query) => $query->where('team_id', $hotel->id)->where('is_available', true))],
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
                ->where('reference', $data['booking_reference'])
                ->where('status', BookingStatus::CheckedIn)
                ->first();

            abort_unless($booking !== null, 422, 'We could not find a checked-in booking with that reference.');

            if ($user !== null) {
                abort_unless(
                    $booking->user_id === $user->id
                    || $booking->guest?->email === $user->email
                    || $user->hasHotelPermission(TeamPermission::TakeRestaurantPayments, $hotel),
                    403,
                );
            }
        }

        $email = $data['contact_email'] ?? $user?->email;
        $guest = $this->resolveGuest($hotel, $user, $data['contact_name'] ?? $user?->name, $data['contact_phone'] ?? $user?->phone, $email);

        $wallet = null;

        if ($data['payment_method'] === 'wallet') {
            abort_unless($user !== null, 422, 'Sign in to pay with your wallet.');
            abort_unless($this->walletSettings->enabled($hotel), 422, 'Wallet payments are not enabled at this hotel.');

            $wallet = $this->wallets->walletForUser($hotel, $user);
            abort_unless($wallet->isActive(), 422, 'Your wallet is not active.');

            $walletAmount = isset($data['wallet_amount']) ? (float) $data['wallet_amount'] : null;
            if ($walletAmount !== null) {
                abort_if($walletAmount > (float) $wallet->balance + 0.01, 422, 'Wallet amount exceeds your balance.');
            }
        }

        $order = $this->orders->create([
            'type' => $type->value,
            'channel' => OrderChannel::Online->value,
            'restaurant_table_id' => $data['restaurant_table_id'] ?? null,
            'guest_id' => $guest?->id,
            'user_id' => $user?->id,
            'booking_id' => $booking?->id,
            'notes' => $data['notes'] ?? null,
            'discount' => 0,
            'tip' => $data['tip'] ?? 0,
            'items' => $data['items'],
        ], $user);

        $order->loadMissing(['guest', 'user', 'hotel', 'items.menuItem']);

        $recipient = $user ?? ($email !== null ? Notification::route('mail', $email) : null);
        $paymentNote = null;

        if ($data['payment_method'] === PaymentProvider::Paystack->value
            || $data['payment_method'] === PaymentProvider::Flutterwave->value) {
            $provider = PaymentProvider::from($data['payment_method']);
            $paymentNote = 'Complete your online payment to confirm this order.';

            if ($recipient !== null) {
                $recipient->notify(new OrderConfirmed($order, $paymentNote));
            }

            $this->notifyStaff($hotel, $order);

            try {
                $payment = $this->payments->createOrderPayment($order, $provider, (float) $order->total, $user);
                $callbackUrl = URL::temporarySignedRoute(
                    'public.payments.callback',
                    now()->addHours(6),
                    ['hotel' => $hotel->slug, 'payment' => $payment->reference],
                );
                $checkout = $this->payments->initialize($payment, $callbackUrl, [
                    'email' => $email ?? $guest?->email,
                    'name' => $data['contact_name'] ?? $user?->name ?? $guest?->full_name,
                ]);
            } catch (PaymentGatewayException $exception) {
                return redirect()->to($this->signedOrderUrl($hotel, $order))
                    ->withErrors(['payment' => $exception->getMessage()]);
            }

            return Inertia::location($checkout->checkoutUrl);
        }

        if ($data['payment_method'] === 'wallet' && $wallet !== null) {
            try {
                $amount = isset($data['wallet_amount']) ? (float) $data['wallet_amount'] : (float) $order->total;
                $this->payments->payOrderWithWallet(
                    order: $order,
                    amount: min($amount, (float) $order->total),
                    actor: $user,
                    wallet: $wallet,
                );
            } catch (WalletException|PaymentGatewayException $exception) {
                return redirect()->to($this->signedOrderUrl($hotel, $order))
                    ->withErrors(['wallet' => $exception->getMessage()]);
            }
        } elseif ($type === OrderType::RoomService && $booking !== null) {
            $this->orders->takePayment($order, [
                'method' => 'room',
                'amount' => (float) $order->total,
                'booking_id' => $booking->id,
            ], $user);
            $paymentNote = 'Charged to your room folio.';
        }

        if ($recipient !== null) {
            $recipient->notify(new OrderConfirmed($order, $paymentNote));
        }

        $this->notifyStaff($hotel, $order);

        return redirect()->to($this->signedOrderUrl($hotel, $order));
    }

    public function index(): Response
    {
        $hotel = $this->hotel();
        $user = auth()->user();

        $orders = Order::query()
            ->with(['items.menuItem', 'table'])
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user?->id)
                    ->orWhereHas('guest', fn ($guest) => $guest->where('email', $user?->email));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Order $order) => $this->orderData($order));

        return Inertia::render('public/order/my-orders', [
            'orders' => $orders,
            'hotelSlug' => $hotel->slug,
        ]);
    }

    public function show(Request $request, string $hotelSlug, string $orderNumber): Response
    {
        $hotel = $this->hotel();
        $order = $this->findOrder($orderNumber);

        abort_unless($request->hasValidSignature() || $this->canAccess($request, $order), 403);

        return Inertia::render('public/order/show', [
            'order' => $this->orderData($order, true),
            'hotelSlug' => $hotel->slug,
            'providers' => collect($this->gateways->available($hotel))
                ->map(fn ($config) => ['value' => $config->provider->value, 'label' => $config->provider->label()])
                ->values()->all(),
            'wallet' => $this->walletOption($hotel, $order),
            'signed' => $request->hasValidSignature(),
        ]);
    }

    public function initializePayment(Request $request, string $hotelSlug, string $orderNumber): BaseResponse
    {
        $hotel = $this->hotel();
        $order = $this->findOrder($orderNumber);

        abort_unless($request->hasValidSignature() || $this->canAccess($request, $order), 403);
        abort_if($order->status === OrderStatus::Cancelled, 422, 'This order cannot be paid.');
        abort_if($order->outstandingAmount() <= 0.01, 422, 'This order is fully paid.');

        $data = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        $provider = PaymentProvider::from($data['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        try {
            $payment = $this->payments->createOrderPayment($order, $provider, $order->outstandingAmount(), $request->user());
            $callbackUrl = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotel->slug, 'payment' => $payment->reference],
            );
            $checkout = $this->payments->initialize($payment, $callbackUrl, [
                'email' => $order->guest?->email ?? $request->user()?->email ?? $order->user?->email,
                'name' => $order->guest?->full_name ?? $request->user()?->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return Inertia::location($checkout->checkoutUrl);
    }

    public function payWithWallet(Request $request, string $hotelSlug, string $orderNumber): RedirectResponse
    {
        $hotel = $this->hotel();
        $order = $this->findOrder($orderNumber);

        abort_unless($request->hasValidSignature() || $this->canAccess($request, $order), 403);
        abort_if($order->status === OrderStatus::Cancelled, 422, 'This order cannot be paid.');
        abort_unless($request->user() !== null, 403, 'Sign in to pay with a wallet.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $this->payments->payOrderWithWallet(
                order: $order,
                amount: (float) $data['amount'],
                actor: $request->user(),
            );
        } catch (WalletException|PaymentGatewayException $exception) {
            return back()->withErrors(['wallet' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order paid from your wallet.')]);

        return redirect()->to($this->signedOrderUrl($hotel, $order));
    }

    private function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    private function findOrder(string $orderNumber): Order
    {
        return Order::query()
            ->with(['items.menuItem', 'table', 'guest', 'user', 'onlinePayments', 'payments'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();
    }

    private function canAccess(Request $request, Order $order): bool
    {
        $user = $request->user();

        return $user !== null && (
            $order->user_id === $user->id
            || $order->guest?->email === $user->email
            || $user->hasHotelPermission(TeamPermission::TakeRestaurantPayments, currentHotel())
        );
    }

    private function resolveGuest(Team $hotel, ?User $user, ?string $name, ?string $phone, ?string $email): ?Guest
    {
        if ($email === null && $phone === null && $user === null) {
            return null;
        }

        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } elseif ($phone) {
            $query->where('phone', $phone);
        } elseif ($user) {
            $query->where('user_id', $user->id);
        }

        $guest = $query->first();

        if ($guest !== null) {
            $guest->update(array_filter([
                'user_id' => $user?->id ?? $guest->user_id,
                'full_name' => $name,
                'phone' => $phone,
            ], fn ($value) => $value !== null));

            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'user_id' => $user?->id,
            'full_name' => $name ?? $user?->name ?? 'Guest',
            'phone' => $phone,
            'email' => $email,
        ]);
    }

    private function notifyStaff(Team $hotel, Order $order): void
    {
        // Staff get their own notification (not the guest confirmation), and
        // the ordering user never receives a second copy as staff.
        $staff = $hotel->members()
            ->whereKeyNot($order->user_id ?? 0)
            ->get()
            ->filter(fn ($member): bool => $member->hasTeamPermission($hotel, TeamPermission::TakeOrders)
                || $member->hasTeamPermission($hotel, TeamPermission::PrepareOrders))
            ->values();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new NewOrderForStaff($order));
        }
    }

    private function signedOrderUrl(Team $hotel, Order $order): string
    {
        return URL::temporarySignedRoute(
            'public.orders.show',
            now()->addDays(7),
            ['hotel' => $hotel->slug, 'orderNumber' => $order->order_number],
        );
    }

    /** @return array<string, mixed>|null */
    private function walletOption(Team $hotel, Order $order): ?array
    {
        if (! $this->walletSettings->enabled($hotel) || $order->outstandingAmount() <= 0.01) {
            return null;
        }

        $wallet = $this->wallets->findForOwner($hotel, $order->user, $order->guest);

        if ($wallet === null || ! $wallet->isActive() || (float) $wallet->balance <= 0) {
            return null;
        }

        return [
            'balance' => (float) $wallet->balance,
            'currency' => $wallet->currency,
            'maxAmount' => round(min($order->outstandingAmount(), (float) $wallet->balance), 2),
        ];
    }

    /** @return array<string, mixed> */
    private function orderData(Order $order, bool $detailed = false): array
    {
        $data = [
            'id' => $order->id,
            'number' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'type' => $order->type->value,
            'typeLabel' => $order->type->label(),
            'channel' => $order->channel->value,
            'table' => $order->table?->name,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'tax' => (float) $order->tax,
            'serviceCharge' => (float) $order->service_charge,
            'tip' => (float) $order->tip,
            'total' => (float) $order->total,
            'paid' => $order->paidAmount(),
            'outstanding' => $order->outstandingAmount(),
            'notes' => $order->notes,
            'createdAt' => $order->created_at?->toDayDateTimeString(),
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->menuItem?->name ?? 'Menu item',
                'quantity' => $item->quantity,
                'unitPrice' => (float) $item->unit_price,
                'notes' => $item->notes,
                'total' => round($item->quantity * (float) $item->unit_price, 2),
            ])->values()->all(),
        ];

        if ($detailed) {
            $data['payments'] = $order->onlinePayments->map(fn ($payment) => [
                'provider' => $payment->provider?->label() ?? 'Online',
                'amount' => (float) $payment->amount,
                'status' => $payment->status?->value,
                'statusLabel' => $payment->status?->label(),
                'reference' => $payment->reference,
                'paidAt' => $payment->paid_at?->toDayDateTimeString(),
            ])->values()->all();
        }

        return $data;
    }
}
