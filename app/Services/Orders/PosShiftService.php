<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\OrderPayment;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosShiftService
{
    public function open(float $openingFloat, User $actor, ?string $notes = null): PosShift
    {
        if (PosShift::query()->whereNull('closed_at')->exists()) {
            throw ValidationException::withMessages(['shift' => 'Close the current shift before opening another.']);
        }

        $shift = DB::transaction(function () use ($openingFloat, $actor, $notes): PosShift {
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
        abort_if(! $shift->isOpen(), 422, 'The shift is already closed.');

        $movement = CashMovement::create([
            'team_id' => $shift->team_id,
            'shift_id' => $shift->id,
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
            'created_by' => $actor->id,
        ]);

        AuditLog::create([
            'team_id' => $shift->team_id,
            'user_id' => $actor->id,
            'action' => 'pos.cash_movement',
            'description' => ucfirst($type).' of '.number_format($amount, 2).' for shift '.$shift->id.'.',
            'meta' => ['shift_id' => $shift->id, 'type' => $type],
            'ip' => request()->ip(),
        ]);

        return $movement;
    }

    public function close(PosShift $shift, float $countedCash, User $actor, ?string $notes = null): PosShift
    {
        abort_if(! $shift->isOpen(), 422, 'The shift is already closed.');

        $expected = $this->expectedCash($shift);

        $shift->forceFill([
            'closed_at' => now(),
            'expected_cash' => $expected,
            'counted_cash' => $countedCash,
            'variance' => round($countedCash - $expected, 2),
            'notes' => $notes ?: $shift->notes,
        ])->save();

        AuditLog::create([
            'team_id' => $shift->team_id,
            'user_id' => $actor->id,
            'action' => 'pos.shift_closed',
            'description' => 'Closed POS shift '.$shift->id.' with variance '.number_format((float) $shift->variance, 2).'.',
            'meta' => ['shift_id' => $shift->id, 'variance' => (float) $shift->variance],
            'ip' => request()->ip(),
        ]);

        return $shift;
    }

    public function expectedCash(PosShift $shift): float
    {
        $cashSales = (float) OrderPayment::query()
            ->whereIn('order_id', $shift->orders()->select('id'))
            ->where('method', 'cash')
            ->sum('amount');

        $adjustments = (float) $shift->cashMovements()
            ->selectRaw("SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END) as total")
            ->value('total');

        return round((float) $shift->opening_float + $cashSales + $adjustments, 2);
    }

    public function summary(PosShift $shift): array
    {
        $orders = $shift->orders()
            ->with(['items', 'payments', 'table'])
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->get();

        $byMethod = $orders
            ->flatMap(fn ($order) => $order->payments)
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
}
