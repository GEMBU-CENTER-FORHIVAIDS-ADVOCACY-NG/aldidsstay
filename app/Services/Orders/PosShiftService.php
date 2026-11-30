<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosShiftService
{
    public function open(float $openingFloat, User $actor, ?string $notes = null): PosShift
    {
        $shift = DB::transaction(function () use ($openingFloat, $actor, $notes): PosShift {
            $existing = PosShift::query()
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages(['shift' => 'Close the current shift before opening another.']);
            }

            $shift = PosShift::create([
                'cashier_id' => $actor->id,
                'opened_at' => now(),
                'opening_float' => $openingFloat,
                'notes' => $notes,
            ]);

            AuditLog::create([
                'team_id' => $shift->team_id,
                'user_id' => $actor->id,
                'action' => 'pos.shift_opened',
                'description' => 'Opened POS shift '.$shift->id.' with float '.number_format($openingFloat, 2).'.',
                'meta' => ['shift_id' => $shift->id],
                'ip' => request()->ip(),
            ]);

            return $shift;
        });

        return $shift;
    }

    public function current(): ?PosShift
    {
        return PosShift::query()->with('cashier')->whereNull('closed_at')->latest('opened_at')->first();
    }

    public function addCashMovement(PosShift $shift, string $type, float $amount, string $reason, User $actor): CashMovement
    {
        return DB::transaction(function () use ($shift, $type, $amount, $reason, $actor): CashMovement {
            $locked = PosShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            abort_if(! $locked->isOpen(), 422, 'The shift is already closed.');

            $movement = CashMovement::create([
                'team_id' => $locked->team_id,
                'shift_id' => $locked->id,
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
                'created_by' => $actor->id,
            ]);

            AuditLog::create([
                'team_id' => $locked->team_id,
                'user_id' => $actor->id,
                'action' => 'pos.cash_movement',
                'description' => ucfirst($type).' of '.number_format($amount, 2).' for shift '.$locked->id.'.',
                'meta' => ['shift_id' => $locked->id, 'type' => $type],
                'ip' => request()->ip(),
            ]);

            return $movement;
        });
    }

    public function close(PosShift $shift, float $countedCash, User $actor, ?string $notes = null): PosShift
    {
        return DB::transaction(function () use ($shift, $countedCash, $actor, $notes): PosShift {
            $locked = PosShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            abort_if(! $locked->isOpen(), 422, 'The shift is already closed.');

            $expected = $this->expectedCash($locked);

            $locked->forceFill([
                'closed_at' => now(),
                'expected_cash' => $expected,
                'counted_cash' => $countedCash,
                'variance' => round($countedCash - $expected, 2),
                'notes' => $notes ?: $locked->notes,
            ])->save();

            AuditLog::create([
                'team_id' => $locked->team_id,
                'user_id' => $actor->id,
                'action' => 'pos.shift_closed',
                'description' => 'Closed POS shift '.$locked->id.' with variance '.number_format((float) $locked->variance, 2).'.',
                'meta' => ['shift_id' => $locked->id, 'variance' => (float) $locked->variance],
                'ip' => request()->ip(),
            ]);

            return $locked;
        });
    }

    public function expectedCash(PosShift $shift): float
    {
        if (! $shift->isOpen() && $shift->expected_cash !== null) {
            return round((float) $shift->expected_cash, 2);
        }

        $cashSales = (float) OrderPayment::query()
            ->whereIn('order_id', $this->activeOrderIds($shift))
            ->where('method', 'cash')
            ->when($shift->closed_at, fn ($query) => $query->whereBetween('paid_at', [$shift->opened_at, $shift->closed_at]), fn ($query) => $query->where('paid_at', '>=', $shift->opened_at))
            ->sum('amount');

        $adjustments = (float) $shift->cashMovements()
            ->selectRaw("SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END) as total")
            ->value('total');

        return round((float) $shift->opening_float + $cashSales + $adjustments, 2);
    }

    /** @return array<string, mixed> */
    public function summary(PosShift $shift): array
    {
        $orders = $shift->orders()
            ->with(['items', 'payments', 'table'])
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->get();

        $byMethod = $orders
            ->flatMap(fn (Order $order) => $order->payments)
            ->filter(function (OrderPayment $payment) use ($shift): bool {
                if ($payment->paid_at === null) {
                    return false;
                }

                return $shift->closed_at
                    ? $payment->paid_at->between($shift->opened_at, $shift->closed_at)
                    : $payment->paid_at->greaterThanOrEqualTo($shift->opened_at);
            })
            ->groupBy('method')
            ->map(fn ($payments, $method) => [
                'method' => $method,
                'total' => round((float) $payments->sum('amount'), 2),
            ])
            ->values()
            ->all();

        return [
            'orders' => $orders->count(),
            'sales' => round((float) $orders->sum('total'), 2),
            'byMethod' => $byMethod,
            'expectedCash' => $this->expectedCash($shift),
            'movements' => $shift->cashMovements()->with('creator')->latest()->get()->map(fn (CashMovement $movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'amount' => (float) $movement->amount,
                'reason' => $movement->reason,
                'user' => $movement->creator?->name,
                'createdAt' => $movement->created_at?->toDayDateTimeString(),
            ])->values()->all(),
        ];
    }

    /**
     * Sales breakdowns used by the X/Z report and CSV export.
     *
     * @return array{byCategory: array<int, array<string, mixed>>, byWaiter: array<int, array<string, mixed>>, byItem: array<int, array<string, mixed>>}
     */
    public function breakdown(PosShift $shift): array
    {
        $orderIds = $this->activeOrderIds($shift);

        $byCategory = DB::table('order_items')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.category_id')
            ->where('order_items.team_id', $shift->team_id)
            ->whereIn('order_items.order_id', $orderIds)
            ->selectRaw('menu_categories.name as label, SUM(order_items.quantity) as quantity, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_categories.id', 'menu_categories.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'label' => $row->label,
                'quantity' => (int) $row->quantity,
                'total' => round((float) $row->total, 2),
            ])
            ->values()
            ->all();

        $byItem = DB::table('order_items')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->where('order_items.team_id', $shift->team_id)
            ->whereIn('order_items.order_id', $orderIds)
            ->selectRaw('menu_items.name as label, SUM(order_items.quantity) as quantity, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_items.id', 'menu_items.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'label' => $row->label,
                'quantity' => (int) $row->quantity,
                'total' => round((float) $row->total, 2),
            ])
            ->values()
            ->all();

        $byWaiter = $shift->orders()
            ->with('waiter')
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->get()
            ->groupBy(fn (Order $order) => $order->waiter?->name ?? 'Unassigned')
            ->map(fn ($orders, string $label) => [
                'label' => $label,
                'orders' => $orders->count(),
                'total' => round((float) $orders->sum('total'), 2),
            ])
            ->values()
            ->all();

        return [
            'byCategory' => $byCategory,
            'byWaiter' => $byWaiter,
            'byItem' => $byItem,
        ];
    }

    /** @return array<int, int> */
    private function activeOrderIds(PosShift $shift): array
    {
        return $shift->orders()
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->pluck('id')
            ->all();
    }
}
