<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\ReservationStatus;
use App\Enums\TeamPermission;
use App\Enums\WalletStatus;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Models\TableReservation;
use App\Models\Wallet;
use App\Services\Orders\OrderService;
use App\Services\Orders\PosShiftService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PosController extends Controller
{
    public function __construct(
        private readonly PosShiftService $shifts,
        private readonly OrderService $orders,
    ) {}

    public function index(string $currentTeam, Request $request): Response
    {
        $this->authorizePos();

        $shift = $this->shifts->current();
        $categories = MenuCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);
        $search = trim($request->string('search')->toString());
        $requestedCategoryId = $request->integer('category');
        $categoryId = $search !== ''
            ? null
            : ($categories->contains(fn (MenuCategory $category) => $category->id === $requestedCategoryId)
                ? $requestedCategoryId
                : $categories->first()?->id);
        $items = MenuItem::query()
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('barcode', $search);
            }))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (MenuItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'price' => (float) $item->price,
                'image' => $item->imageUrl(),
                'isAvailable' => $item->is_available,
                'station' => $item->station?->value ?? 'kitchen',
                'barcode' => $item->barcode,
            ]);

        return Inertia::render('admin/pos/index', [
            'shift' => $shift === null ? null : [
                'id' => $shift->id,
                'openedAt' => $shift->opened_at?->toDayDateTimeString(),
                'cashier' => $shift->cashier?->name,
                'openingFloat' => (float) $shift->opening_float,
                'summary' => $this->shifts->summary($shift),
            ],
            'recentShifts' => PosShift::query()
                ->with('cashier')
                ->whereNotNull('closed_at')
                ->latest('closed_at')
                ->limit(10)
                ->get()
                ->map(fn (PosShift $closed) => [
                    'id' => $closed->id,
                    'cashier' => $closed->cashier?->name,
                    'openedAt' => $closed->opened_at?->toDayDateTimeString(),
                    'closedAt' => $closed->closed_at?->toDayDateTimeString(),
                    'expectedCash' => (float) $closed->expected_cash,
                    'countedCash' => (float) $closed->counted_cash,
                    'variance' => (float) $closed->variance,
                ])->values()->all(),
            'categories' => $categories,
            'categoryId' => $categoryId,
            'search' => $search,
            'items' => $items,
            'tables' => $this->tableData(),
            'openOrders' => Order::query()
                ->with(['table', 'items.menuItem', 'payments'])
                ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Delivered, OrderStatus::Cancelled])
                ->latest()
                ->paginate(20, ['*'], 'open_orders_page')
                ->withQueryString()
                ->through(fn (Order $order) => [
                    'id' => $order->id,
                    'number' => $order->order_number,
                    'status' => $order->status->value,
                    'statusLabel' => $order->status->label(),
                    'table' => $order->table?->name,
                    'total' => (float) $order->total,
                    'paid' => $order->paidAmount(),
                    'outstanding' => $order->outstandingAmount(),
                    'items' => $order->items->map(fn ($item) => [
                        'id' => $item->id,
                        'menuItemId' => $item->menu_item_id,
                        'name' => $item->menuItem?->name ?? 'Menu item',
                        'quantity' => $item->quantity,
                    ])->values()->all(),
                ]),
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
            'onlineProviders' => currentHotel() === null ? [] : collect(app(PaymentSettings::class)->available(currentHotel()))
                ->map(fn ($config) => ['value' => $config->provider->value, 'label' => $config->provider->label()])
                ->values()->all(),
            'paymentMethods' => [
                ['value' => PaymentProvider::Cash->value, 'label' => 'Cash'],
                ['value' => PaymentProvider::Pos->value, 'label' => 'POS card'],
                ['value' => PaymentProvider::BankTransfer->value, 'label' => 'Bank transfer'],
                ['value' => PaymentProvider::Wallet->value, 'label' => 'Wallet'],
                ['value' => 'room', 'label' => 'Charge to room'],
            ],
        ]);
    }

    public function openShift(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('manage', PosShift::class);

        $data = $request->validate([
            'opening_float' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->shifts->open((float) $data['opening_float'], $request->user(), $data['notes'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('POS shift opened.')]);

        return back();
    }

    public function closeShift(Request $request, string $currentTeam, string $shift): RedirectResponse
    {
        $model = PosShift::query()->findOrFail($shift);
        Gate::authorize('manage', $model);

        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->shifts->close($model, (float) $data['counted_cash'], $request->user(), $data['notes'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('POS shift closed.')]);

        return back();
    }

    public function cashMovement(Request $request, string $currentTeam, string $shift): RedirectResponse
    {
        $model = PosShift::query()->findOrFail($shift);
        Gate::authorize('manage', $model);

        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $this->shifts->addCashMovement($model, $data['type'], (float) $data['amount'], $data['reason'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cash movement recorded.')]);

        return back();
    }

    public function orderStatus(Request $request, string $currentTeam, string $order): RedirectResponse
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

    public function transferTable(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'restaurant_table_id' => ['required', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($query) => $query->where('team_id', currentHotelId())->where('is_active', true))],
        ]);

        abort_if($model->status->isClosed(), 422, 'Closed orders cannot be transferred.');

        $target = RestaurantTable::query()->findOrFail($data['restaurant_table_id']);

        $occupied = Order::query()
            ->whereKeyNot($model->id)
            ->where('restaurant_table_id', $target->id)
            ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Delivered, OrderStatus::Cancelled])
            ->exists();

        abort_if($occupied, 422, 'That table already has an active order.');

        $previous = $model->table?->name;
        $model->forceFill(['restaurant_table_id' => $target->id])->save();

        AuditLog::create([
            'team_id' => $model->team_id,
            'user_id' => $request->user()?->id,
            'action' => 'orders.table_transferred',
            'description' => 'Transferred order '.$model->order_number.' from '.($previous ?? 'unassigned').' to '.$target->name.'.',
            'meta' => ['order_id' => $model->id, 'table_id' => $target->id],
            'ip' => $request->ip(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order transferred to '.$target->name.'.')]);

        return back();
    }

    public function addItems(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', Rule::exists('menu_items', 'id')
                ->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->orders->addItems($model, $data['items'], $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Items added to order.')]);

        return back();
    }

    public function mergeOrders(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $target = Order::query()->findOrFail($order);
        Gate::authorize('update', $target);

        $data = $request->validate([
            'source_order_id' => ['required', 'integer', Rule::exists('orders', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
        ]);

        $source = Order::query()->findOrFail($data['source_order_id']);

        try {
            $this->orders->mergeInto($target, $source, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Orders merged.')]);

        return back();
    }

    public function splitOrder(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $newOrder = $this->orders->splitItems($model, $data['items'], $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Split bill created: '.$newOrder->order_number.'.')]);

        return back();
    }

    public function voidItem(Request $request, string $currentTeam, string $order, string $item): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('delete', $model);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $orderItem = $model->items()->whereKey($item)->firstOrFail();

        try {
            $this->orders->removeItem($model, $orderItem, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Item voided: '.$data['reason'])]);

        return back();
    }

    public function paymentLink(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('takePayment', $model);

        abort_if($model->status === OrderStatus::Cancelled, 422, 'Cancelled orders cannot be paid.');
        abort_if($model->outstandingAmount() <= 0.01, 422, 'This order is fully paid.');

        $data = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        $provider = PaymentProvider::from($data['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment provider.');

        $payments = app(PaymentService::class);

        try {
            $payment = $payments->createOrderPayment($model, $provider, $model->outstandingAmount(), $request->user());
            $callbackUrl = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => currentHotel()?->slug, 'payment' => $payment->reference],
            );
            $checkout = $payments->initialize($payment, $callbackUrl, [
                'email' => $model->guest?->email ?? $model->user?->email ?? $request->user()?->email,
                'name' => $model->guest?->full_name ?? $model->user?->name ?? $request->user()?->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->away($checkout->checkoutUrl);
    }

    public function takePayment(Request $request, string $currentTeam, string $order): RedirectResponse
    {
        $model = Order::query()->findOrFail($order);
        Gate::authorize('takePayment', $model);

        abort_if($model->status === OrderStatus::Cancelled, 422, 'Cancelled orders cannot be paid.');

        // Backward-compatible: accept a single payment or repeatable payments[] rows.
        if (! $request->has('payments')) {
            $request->merge([
                'payments' => [[
                    'method' => $request->input('method'),
                    'amount' => $request->input('amount'),
                    'reference' => $request->input('reference'),
                    'booking_id' => $request->input('booking_id'),
                    'wallet_id' => $request->input('wallet_id'),
                ]],
            ]);
        }

        $data = $request->validate([
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', Rule::in([
                PaymentProvider::Cash->value,
                PaymentProvider::Pos->value,
                PaymentProvider::BankTransfer->value,
                PaymentProvider::Wallet->value,
                'room',
            ])],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference' => ['nullable', 'string', 'max:60'],
            'payments.*.booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'payments.*.wallet_id' => [
                'nullable',
                'integer',
                Rule::exists('wallets', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId())),
            ],
        ]);

        $rows = collect($data['payments'])->values();
        $total = (float) $rows->sum(fn (array $row) => (float) $row['amount']);
        $outstanding = $model->outstandingAmount();
        $isSingleCashTender = $rows->count() === 1
            && ($rows[0]['method'] ?? null) === PaymentProvider::Cash->value
            && $total >= $outstanding;
        if (! $isSingleCashTender && $total > $outstanding + 0.01) {
            return back()
                ->withErrors(['amount' => 'The total payment amount cannot exceed the outstanding balance of '.number_format(max(0, $outstanding), 2).'.'])
                ->withInput();
        }

        try {
            foreach ($rows as $row) {
                $model->refresh();
                $this->orders->takePayment($model, [
                    'method' => $row['method'],
                    'amount' => (float) $row['amount'],
                    'reference' => $row['reference'] ?? null,
                    'booking_id' => $row['booking_id'] ?? null,
                    'wallet_id' => $row['wallet_id'] ?? null,
                ], $request->user());
            }
        } catch (PaymentGatewayException|WalletException $exception) {
            return back()->withErrors(['amount' => $exception->getMessage()])->withInput();
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $rows->count() > 1 ? __('Payments recorded.') : __('Payment recorded.'),
        ]);

        return back();
    }

    public function kitchen(Request $request): Response|RedirectResponse
    {
        $this->authorizeKitchen();

        $station = $request->string('station')->toString();
        $validStations = ['kitchen', 'bar', 'other'];

        if ($station !== '' && ! in_array($station, $validStations, true)) {
            return redirect()->route('admin.pos.kitchen', Route::current()->parameter('current_team'));
        }

        $transform = fn (Order $order) => [
            'id' => $order->id,
            'number' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'type' => $order->type->value,
            'table' => $order->table?->name,
            'waiter' => $order->waiter?->name,
            'notes' => $order->notes,
            'createdAt' => $order->created_at?->diffForHumans(),
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->menuItem?->name ?? 'Menu item',
                'quantity' => $item->quantity,
                'notes' => $item->notes,
                'station' => $item->menuItem?->station?->value ?? 'kitchen',
            ])->values()->all(),
        ];

        $orders = [];

        foreach ([OrderStatus::Pending, OrderStatus::Preparing, OrderStatus::Ready] as $status) {
            $orders[$status->value] = Order::query()
                ->with(['table', 'items.menuItem', 'waiter'])
                ->where('status', $status)
                ->when($station !== '', fn ($query) => $query->whereHas(
                    'items.menuItem',
                    fn ($item) => $item->where('station', $station),
                ))
                ->latest()
                ->paginate(12, ['*'], $status->value.'_page')
                ->withQueryString()
                ->through($transform);
        }

        return Inertia::render('admin/pos/kitchen', [
            'orders' => $orders,
            'station' => $station !== '' ? $station : null,
        ]);
    }

    public function kitchenTicket(string $currentTeam, string $order): Response
    {
        $model = Order::query()
            ->with(['items.menuItem', 'table', 'waiter', 'guest'])
            ->findOrFail($order);
        Gate::authorize('view', $model);

        return Inertia::render('admin/pos/ticket', [
            'order' => [
                'id' => $model->id,
                'number' => $model->order_number,
                'statusLabel' => $model->status->label(),
                'typeLabel' => $model->type->label(),
                'table' => $model->table?->name,
                'guest' => $model->guest?->full_name,
                'waiter' => $model->waiter?->name,
                'notes' => $model->notes,
                'createdAt' => $model->created_at?->toDayDateTimeString(),
                'items' => $model->items->map(fn ($item) => [
                    'name' => $item->menuItem?->name ?? 'Menu item',
                    'quantity' => $item->quantity,
                    'notes' => $item->notes,
                    'station' => $item->menuItem?->station?->value ?? 'kitchen',
                ])->values()->all(),
            ],
            'hotel' => [
                'name' => currentHotel()?->name ?? config('app.name'),
            ],
        ]);
    }

    public function shiftReport(string $currentTeam, string $shift, Request $request): Response|HttpResponse|StreamedResponse
    {
        $this->authorizeReports();

        $model = PosShift::query()->with('cashier')->findOrFail($shift);
        $type = $request->string('type')->toString() === 'z' ? 'z' : 'x';
        $summary = $this->shifts->summary($model);
        $breakdown = $this->shifts->breakdown($model);

        $report = [
            'type' => strtoupper($type),
            'shiftId' => $model->id,
            'cashier' => $model->cashier?->name,
            'openedAt' => $model->opened_at?->toDayDateTimeString(),
            'closedAt' => $model->closed_at?->toDayDateTimeString(),
            'status' => $model->isOpen() ? 'Open' : 'Closed',
            'openingFloat' => (float) $model->opening_float,
            'expectedCash' => (float) $model->expected_cash,
            'countedCash' => $model->counted_cash === null ? null : (float) $model->counted_cash,
            'variance' => $model->variance === null ? null : (float) $model->variance,
            'notes' => $model->notes,
            'orders' => $summary['orders'],
            'sales' => $summary['sales'],
            'byMethod' => $summary['byMethod'],
            'byCategory' => $breakdown['byCategory'],
            'byWaiter' => $breakdown['byWaiter'],
            'byItem' => $breakdown['byItem'],
            'movements' => $summary['movements'],
        ];

        $export = $request->string('export')->toString();

        if ($export === 'pdf') {
            return $this->reportPdf($report, $request->boolean('print'));
        }

        if ($request->boolean('export')) {
            return $this->reportCsv($report);
        }

        return Inertia::render('admin/pos/report', [
            'report' => $report,
            'downloadUrl' => route('admin.pos.shifts.report', [$currentTeam, $model->id, 'type' => $type, 'export' => 1]),
            'printUrl' => route('admin.pos.shifts.report', [$currentTeam, $model->id, 'type' => $type, 'export' => 'pdf', 'print' => 1]),
        ]);
    }

    /** @param array<string, mixed> $report */
    private function reportPdf(array $report, bool $inline): HttpResponse
    {
        $hotel = currentHotel();
        $currency = $hotel?->currency ?? 'NGN';
        $money = fn (float|int|null $amount): string => $currency.' '.number_format((float) $amount, 2);
        $sections = [
            [
                'title' => 'Sales by method',
                'headers' => ['Payment method', 'Revenue'],
                'rows' => collect($report['byMethod'])->map(fn (array $row) => [
                    $row['method'],
                    $money($row['total']),
                ])->all(),
                'totals' => ['Grand total', $money(array_sum(array_column($report['byMethod'], 'total')))],
            ],
            [
                'title' => 'Sales by category',
                'headers' => ['Category', 'Quantity', 'Revenue'],
                'rows' => collect($report['byCategory'])->map(fn (array $row) => [
                    $row['label'],
                    $row['quantity'],
                    $money($row['total']),
                ])->all(),
                'totals' => [
                    'Grand total',
                    array_sum(array_column($report['byCategory'], 'quantity')),
                    $money(array_sum(array_column($report['byCategory'], 'total'))),
                ],
            ],
            [
                'title' => 'Sales by waiter',
                'headers' => ['Waiter', 'Orders', 'Revenue'],
                'rows' => collect($report['byWaiter'])->map(fn (array $row) => [
                    $row['label'],
                    $row['orders'],
                    $money($row['total']),
                ])->all(),
                'totals' => [
                    'Grand total',
                    array_sum(array_column($report['byWaiter'], 'orders')),
                    $money(array_sum(array_column($report['byWaiter'], 'total'))),
                ],
            ],
            [
                'title' => 'Top menu items',
                'headers' => ['Menu item', 'Quantity', 'Revenue'],
                'rows' => collect($report['byItem'])->map(fn (array $row) => [
                    $row['label'],
                    $row['quantity'],
                    $money($row['total']),
                ])->all(),
                'totals' => [
                    'Grand total',
                    array_sum(array_column($report['byItem'], 'quantity')),
                    $money(array_sum(array_column($report['byItem'], 'total'))),
                ],
            ],
            [
                'title' => 'Cash movements',
                'headers' => ['Movement', 'Amount'],
                'rows' => collect($report['movements'])->map(fn (array $row) => [
                    $row['type'].' · '.$row['reason'],
                    $money($row['amount']),
                ])->all(),
                'totals' => [
                    'Net cash movement',
                    $money(array_reduce(
                        $report['movements'],
                        fn (float $total, array $row) => $total + ($row['type'] === 'in' ? 1 : -1) * (float) $row['amount'],
                        0,
                    )),
                ],
            ],
        ];
        $filename = sprintf('pos-%s-shift-%s-%s.pdf', strtolower($report['type']), $report['shiftId'], now()->toDateString());
        $pdf = Pdf::loadView('reports.pos-shift-pdf', [
            'hotel' => $hotel,
            'report' => $report,
            'sections' => $sections,
            'money' => $money,
        ]);

        return $inline ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /** @return array<int, array<string, mixed>> */
    private function tableData(): array
    {
        $activeOrders = Order::query()
            ->with(['items.menuItem', 'payments'])
            ->whereNotNull('restaurant_table_id')
            ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Delivered, OrderStatus::Cancelled])
            ->get()
            ->groupBy('restaurant_table_id');

        $reservations = TableReservation::query()
            ->whereDate('reservation_date', today())
            ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::Seated])
            ->get()
            ->groupBy('restaurant_table_id');

        return RestaurantTable::query()
            ->orderBy('name')
            ->get()
            ->map(function (RestaurantTable $table) use ($activeOrders, $reservations): array {
                $orders = $activeOrders->get($table->id, collect());

                $status = 'free';
                $label = 'Free';
                $activeOrder = null;

                if (! $table->is_active) {
                    $status = 'inactive';
                    $label = 'Inactive';
                } elseif ($orders->isNotEmpty()) {
                    $first = $orders->first();
                    $activeOrder = [
                        'id' => $first->id,
                        'number' => $first->order_number,
                        'statusLabel' => $first->status->label(),
                    ];

                    $billReady = $orders->every(fn (Order $order) => $order->outstandingAmount() <= 0.01);
                    $status = $billReady ? 'bill_requested' : 'occupied';
                    $label = $billReady ? 'Bill ready' : 'Occupied';
                } elseif ($reservations->has($table->id)) {
                    $status = 'reserved';
                    $label = 'Reserved';
                }

                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'isActive' => $table->is_active,
                    'status' => $status,
                    'statusLabel' => $label,
                    'activeOrder' => $activeOrder,
                ];
            })
            ->sortBy(fn (array $row) => [
                'bill_requested' => 0,
                'free' => 1,
                'occupied' => 2,
                'reserved' => 3,
                'inactive' => 4,
            ][$row['status']])
            ->values()
            ->all();
    }

    private function authorizePos(): void
    {
        $user = request()->user();

        abort_unless(
            $user?->hasHotelPermission(TeamPermission::TakeOrders, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::ManageShifts, currentHotel()),
            403,
        );
    }

    private function authorizeKitchen(): void
    {
        $user = request()->user();

        abort_unless(
            $user?->hasHotelPermission(TeamPermission::PrepareOrders, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::TakeOrders, currentHotel()),
            403,
        );
    }

    private function authorizeReports(): void
    {
        $user = request()->user();

        abort_unless(
            $user?->hasHotelPermission(TeamPermission::ViewReports, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::ManageShifts, currentHotel()),
            403,
        );
    }

    /** @param array<string, mixed> $report */
    private function reportCsv(array $report): StreamedResponse
    {
        $filename = 'pos-'.strtolower($report['type']).'-shift-'.$report['shiftId'].'-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w+');

            fputcsv($handle, ['POS '.$report['type'].' report']);
            fputcsv($handle, ['Shift', $report['shiftId']]);
            fputcsv($handle, ['Cashier', $report['cashier'] ?? '']);
            fputcsv($handle, ['Status', $report['status']]);
            fputcsv($handle, ['Opened', $report['openedAt'] ?? '']);
            fputcsv($handle, ['Closed', $report['closedAt'] ?? '']);
            fputcsv($handle, ['Opening float', $report['openingFloat']]);
            fputcsv($handle, ['Expected cash', $report['expectedCash']]);
            fputcsv($handle, ['Counted cash', $report['countedCash'] ?? '']);
            fputcsv($handle, ['Variance', $report['variance'] ?? '']);
            fputcsv($handle, ['Grand total orders', $report['orders']]);
            fputcsv($handle, ['Grand total sales', $report['sales']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Section', 'Label', 'Quantity', 'Amount']);

            foreach ($report['byMethod'] as $row) {
                fputcsv($handle, ['Payment method', $row['method'], '', $row['total']]);
            }
            fputcsv($handle, ['Payment method', 'Grand total', '', array_sum(array_column($report['byMethod'], 'total'))]);

            foreach ($report['byCategory'] as $row) {
                fputcsv($handle, ['Category', $row['label'], $row['quantity'], $row['total']]);
            }
            fputcsv($handle, ['Category', 'Grand total', array_sum(array_column($report['byCategory'], 'quantity')), array_sum(array_column($report['byCategory'], 'total'))]);

            foreach ($report['byWaiter'] as $row) {
                fputcsv($handle, ['Waiter', $row['label'], $row['orders'], $row['total']]);
            }
            fputcsv($handle, ['Waiter', 'Grand total', array_sum(array_column($report['byWaiter'], 'orders')), array_sum(array_column($report['byWaiter'], 'total'))]);

            foreach ($report['byItem'] as $row) {
                fputcsv($handle, ['Menu item', $row['label'], $row['quantity'], $row['total']]);
            }
            fputcsv($handle, ['Menu item', 'Grand total', array_sum(array_column($report['byItem'], 'quantity')), array_sum(array_column($report['byItem'], 'total'))]);

            foreach ($report['movements'] as $row) {
                fputcsv($handle, ['Cash movement', $row['type'].' · '.$row['reason'], '', $row['amount']]);
            }
            $netMovement = array_reduce(
                $report['movements'],
                fn (float $total, array $row) => $total + ($row['type'] === 'in' ? 1 : -1) * (float) $row['amount'],
                0,
            );
            fputcsv($handle, ['Cash movement', 'Net movement', '', $netMovement]);

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
