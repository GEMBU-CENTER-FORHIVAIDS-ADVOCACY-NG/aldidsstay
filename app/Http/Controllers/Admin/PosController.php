<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\RestaurantTable;
use App\Services\Orders\PosShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(private readonly PosShiftService $shifts) {}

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
                ->with(['items' => fn ($query) => $query->where('is_available', true)->orderBy('name')])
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
                    ])->values()->all(),
                ])->values()->all(),
            'tables' => RestaurantTable::query()
                ->orderBy('name')
                ->get()
                ->map(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'isActive' => $table->is_active,
                ])->values()->all(),
            'openOrders' => Order::query()
                ->with(['table', 'items', 'payments'])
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
                    'outstanding' => $order->outstandingAmount(),
                ])->values()->all(),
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
        Gate::authorize('manage', PosShift::class);

        $model = PosShift::query()->findOrFail($shift);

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
        Gate::authorize('manage', PosShift::class);

        $model = PosShift::query()->findOrFail($shift);

        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $this->shifts->addCashMovement($model, $data['type'], (float) $data['amount'], $data['reason'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cash movement recorded.')]);

        return back();
    }

    private function authorizePos(): void
    {
        $user = request()->user();

        abort_unless(
            $user?->hasHotelPermission(TeamPermission::TakeOrders, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::TakePayments, currentHotel())
                || $user?->hasHotelPermission(TeamPermission::ManageShifts, currentHotel()),
            403,
        );
    }
}
