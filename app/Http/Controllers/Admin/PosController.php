<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\ReservationStatus;
use App\Enums\TeamPermission;
use App\Enums\WalletStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Models\TableReservation;
use App\Models\Wallet;
use App\Services\Orders\OrderService;
use App\Services\Orders\PosShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PosController extends Controller
{
    public function __construct(
        private readonly PosShiftService $shifts,
        private readonly OrderService $orders,
    ) {}

    public function index(string $currentTeam): Response
    {
        $this->authorizePos();

        $shift = $this->shifts->current();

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
            'categories' => MenuCategory::query()
                ->where('is_active', true)
                ->with(['items' => fn ($query) => $query->orderBy('name')])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (MenuCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'items' => $category->items->map(fn (MenuItem $item) => [
                        'id' => $item->id,
                        'name' => $item->name,
                        'price' => (float) $item->price,
                        'image' => $item->imageUrl(),
                        'isAvailable' => $item->is_available,
                    ])->values()->all(),
                ])->values()->all(),
            'tables' => $this->tableData(),
            'openOrders' => Order::query()
                ->with(['table', 'items.menuItem', 'payments'])
                ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Delivered, OrderStatus::Cancelled])
                ->latest()
                ->limit(30)
                ->get()
                ->map(fn (Order $order) => [
                    'id' => $order->id,
                    'number' => $order->order_number,
                    'status' => $order->status->value,
                    'statusLabel' => $order->status->label(),
                    'table' => $order->table?->name,
                    'total' => (float) $order->total,
                    'paid' => $order->paidAmount(),
                    'outstanding' => $order->outstandingAmount(),
                    'items' => $order->items->map(fn ($item) => [
                        'name' => $item->menuItem?->name ?? 'Menu item',
                        'quantity' => $item->quantity,
                    ])->values()->all(),
                ])->values()->all(),
            'bookings' => Booking::query()
                ->with(['room', 'guest', 'user'])
                ->where('status', BookingStatus::CheckedIn)
                ->limit(50)
                ->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'label' => $booking->room?->number.' · '.($booking->guest?->full_name ?? $booking->user?->name ?? 'Guest'),
                ])->values()->all(),
            'wallets' => Wallet::query()
                ->with('guest', 'user')
                ->where('status', WalletStatus::Active)
                ->limit(50)
                ->get()
                ->map(fn (Wallet $wallet) => [
                    'id' => $wallet->id,
                    'label' => $wallet->user?->name ?? $wallet->guest?->full_name ?? 'Wallet '.$wallet->id,
                ])->values()->all(),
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
            'wallet_id' => ['nullable', 'integer', Rule::exists('wallets', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'pin' => ['nullable', 'string', 'max:10'],
        ]);

        $this->orders->takePayment($model, $data, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment recorded.')]);

        return back();
    }

    public function kitchen(): Response
    {
        $this->authorizePos();

        $orders = Order::query()
            ->with(['table', 'items.menuItem', 'waiter'])
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Preparing, OrderStatus::Ready])
            ->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'preparing' THEN 1 ELSE 2 END")
            ->latest()
            ->get()
            ->map(fn (Order $order) => [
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
                ])->values()->all(),
            ])->values()->all();

        return Inertia::render('admin/pos/kitchen', ['orders' => $orders]);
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
                ])->values()->all(),
            ],
            'hotel' => [
                'name' => currentHotel()?->name ?? config('app.name'),
            ],
        ]);
    }

    public function shiftReport(string $currentTeam, string $shift, Request $request): Response|StreamedResponse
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

        if ($request->boolean('export')) {
            return $this->reportCsv($report);
        }

        return Inertia::render('admin/pos/report', [
            'report' => $report,
            'downloadUrl' => route('admin.pos.shifts.report', [$currentTeam, $model->id, 'type' => $type, 'export' => 1]),
        ]);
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
                || $user?->hasHotelPermission(TeamPermission::TakePayments, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::ManageShifts, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::PrepareOrders, currentHotel()),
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
            fputcsv($handle, ['Orders', $report['orders']]);
            fputcsv($handle, ['Sales', $report['sales']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Section', 'Label', 'Quantity', 'Amount']);

            foreach ($report['byMethod'] as $row) {
                fputcsv($handle, ['Payment method', $row['method'], '', $row['total']]);
            }

            foreach ($report['byCategory'] as $row) {
                fputcsv($handle, ['Category', $row['label'], $row['quantity'], $row['total']]);
            }

            foreach ($report['byWaiter'] as $row) {
                fputcsv($handle, ['Waiter', $row['label'], $row['orders'], $row['total']]);
            }

            foreach ($report['byItem'] as $row) {
                fputcsv($handle, ['Menu item', $row['label'], $row['quantity'], $row['total']]);
            }

            foreach ($report['movements'] as $row) {
                fputcsv($handle, ['Cash movement', $row['type'].' · '.$row['reason'], '', $row['amount']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
