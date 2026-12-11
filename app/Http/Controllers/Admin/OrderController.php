<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Enums\WalletStatus;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Wallet;
use App\Services\Orders\OrderService;
use App\Services\Orders\PosShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PosShiftService $shifts,
    ) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Order::class);

        $orders = Order::query()
            ->with(['table', 'guest', 'waiter', 'items', 'payments'])
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->string('channel')->toString(), fn ($query, $channel) => $query->where('channel', $channel))
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('order_number', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', fn ($guest) => $guest->where('full_name', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Order $order) => $this->data($order));

        return Inertia::render('admin/orders/index', [
            'orders' => $orders,
            'filters' => [
                'q' => $request->string('q')->toString(),
                'status' => $request->string('status')->toString(),
                'channel' => $request->string('channel')->toString(),
            ],
            'statuses' => $this->options(OrderStatus::cases()),
            'channels' => $this->options(OrderChannel::cases()),
        ]);
    }

    public function show(string $currentTeam, string $order): Response
    {
        $model = Order::query()->with(['items.menuItem', 'payments.receiver', 'table', 'guest', 'booking', 'waiter', 'cashier'])->findOrFail($order);
        Gate::authorize('view', $model);

        return Inertia::render('admin/orders/show', [
            'order' => $this->data($model, true),
            'statuses' => $this->options(OrderStatus::cases()),
            'paymentMethods' => [
                ['value' => PaymentProvider::Cash->value, 'label' => 'Cash'],
                ['value' => PaymentProvider::Pos->value, 'label' => 'POS card'],
                ['value' => PaymentProvider::BankTransfer->value, 'label' => 'Bank transfer'],
                ['value' => PaymentProvider::Wallet->value, 'label' => 'Wallet'],
                ['value' => 'room', 'label' => 'Charge to room'],
            ],
            'bookings' => Booking::query()
                ->with(['room', 'guest', 'user'])
                ->where('status', BookingStatus::CheckedIn)
                ->limit(50)
                ->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'label' => $booking->room?->number.' · '.($booking->guest?->full_name ?? $booking->user?->name ?? 'Guest'),
                ])->values()->all(),
            'customers' => Customer::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'phone'])
                ->map(fn (Customer $customer) => [
                    'id' => $customer->id,
                    'label' => $customer->name.($customer->phone ? ' ('.$customer->phone.')' : ''),
                ])->values()->all(),
            'wallets' => Wallet::query()
                ->with('guest', 'user', 'customer')
                ->where('status', WalletStatus::Active)
                ->limit(100)
                ->get()
                ->map(fn (Wallet $wallet) => [
                    'id' => $wallet->id,
                    'label' => $wallet->user?->name ?? $wallet->guest?->full_name ?? $wallet->customer?->name ?? 'Wallet '.$wallet->id,
                ])->values()->all(),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Order::class);

        $data = $request->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'channel' => ['required', Rule::enum(OrderChannel::class)],
            'restaurant_table_id' => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'guest_id' => ['nullable', 'integer', Rule::exists('guests', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tip' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', Rule::exists('menu_items', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        if ((float) ($data['discount'] ?? 0) > 0
            && ! $request->user()?->hasHotelPermission(TeamPermission::ApproveDiscounts, currentHotel())) {
            abort(403, 'A manager must approve discounts.');
        }

        $shiftId = null;

        if ($data['channel'] === OrderChannel::Pos->value) {
            $shift = $this->shifts->current();

            if ($shift === null) {
                return back()->withErrors(['channel' => 'Open a POS shift before taking orders.'])->withInput();
            }

            $shiftId = $shift->id;
        }

        $order = $this->orders->create([...$data, 'user_id' => $request->user()?->id, 'shift_id' => $shiftId], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order '.$order->order_number.' created.')]);

        return to_route('admin.orders.show', [$currentTeam, $order->id]);
    }

    public function updateStatus(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);

        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
        ]);

        $status = OrderStatus::from($data['status']);

        if (in_array($status, [OrderStatus::Preparing, OrderStatus::Ready], true)) {
            Gate::authorize('prepare', $model);
        } else {
            Gate::authorize('update', $model);
        }

        if ($status === OrderStatus::Cancelled) {
            Gate::authorize('delete', $model);
        }

        $this->orders->updateStatus($model, $status, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order status updated.')]);

        return back();
    }

    public function takePayment(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('takePayment', $model);

        abort_if($model->status === OrderStatus::Cancelled, 422, 'Cancelled orders cannot be paid.');

        $data = $request->validate([
            'method' => ['required', Rule::in([
                PaymentProvider::Cash->value,
                PaymentProvider::Pos->value,
                PaymentProvider::BankTransfer->value,
                PaymentProvider::Wallet->value,
                'room',
            ])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:60'],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'wallet_id' => [
                'nullable',
                'integer',
                Rule::exists('wallets', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId())),
            ],
        ]);

        try {
            $this->orders->takePayment($model, $data, $request->user());
        } catch (PaymentGatewayException|WalletException $exception) {
            return back()->withErrors(['amount' => $exception->getMessage()])->withInput();
        } catch (ValidationException $exception) {
            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment recorded.')]);

        return back();
    }

    public function receipt(string $currentTeam, string $order): Response
    {
        $model = Order::query()
            ->with(['items.menuItem', 'payments.receiver', 'table', 'guest', 'booking.room', 'waiter'])
            ->findOrFail($order);
        Gate::authorize('view', $model);

        return Inertia::render('admin/orders/receipt', [
            'order' => $this->data($model, true),
            'hotel' => [
                'name' => currentHotel()?->name ?? config('app.name'),
                'address' => currentHotel()?->address,
                'phone' => currentHotel()?->phone,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Order $order, bool $detailed = false): array
    {
        $data = [
            'id' => $order->id,
            'number' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'type' => $order->type->value,
            'typeLabel' => $order->type->label(),
            'channel' => $order->channel->value,
            'channelLabel' => $order->channel->label(),
            'table' => $order->table?->name,
            'guestName' => $order->guest?->full_name,
            'waiter' => $order->waiter?->name,
            'total' => (float) $order->total,
            'paid' => $order->paidAmount(),
            'outstanding' => $order->outstandingAmount(),
            'createdAt' => $order->created_at?->toDayDateTimeString(),
        ];

        if ($detailed) {
            $data += [
                'notes' => $order->notes,
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount,
                'tax' => (float) $order->tax,
                'serviceCharge' => (float) $order->service_charge,
                'tip' => (float) $order->tip,
                'bookingReference' => $order->booking?->reference,
                'room' => $order->booking?->room?->number,
                'cashier' => $order->cashier?->name,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->menuItem?->name ?? 'Menu item',
                    'quantity' => $item->quantity,
                    'unitPrice' => (float) $item->unit_price,
                    'notes' => $item->notes,
                    'total' => round($item->quantity * (float) $item->unit_price, 2),
                ])->values()->all(),
                'payments' => $order->payments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'method' => $payment->method,
                    'amount' => (float) $payment->amount,
                    'reference' => $payment->reference,
                    'receiver' => $payment->receiver?->name,
                    'paidAt' => $payment->paid_at?->toDayDateTimeString(),
                ])->values()->all(),
                'onlinePayments' => $order->onlinePayments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'method' => $payment->provider?->label() ?? $payment->provider?->value,
                    'amount' => (float) $payment->amount,
                    'reference' => $payment->reference,
                    'paidAt' => $payment->paid_at?->toDayDateTimeString(),
                ])->values()->all(),
            ];
        }

        return $data;
    }

    /** @return array<int, array{value: string, label: string}> */
    private function options(array $cases): array
    {
        return collect($cases)
            ->map(fn ($case) => ['value' => $case->value, 'label' => $case->label()])
            ->values()
            ->all();
    }
}
