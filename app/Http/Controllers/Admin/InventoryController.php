<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', InventoryItem::class);

        $q = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $items = InventoryItem::query()
            ->when($q !== '', fn ($query) => $query->where(function ($query) use ($q): void {
                $query->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%');
            }))
            ->when($status === 'low', fn ($query) => $query->whereColumn('current_stock', '<=', 'reorder_level'))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($status === '' || $status === 'active', fn ($query) => $status === 'active' ? $query->where('is_active', true) : $query)
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InventoryItem $item) => $this->data($item));

        return Inertia::render('admin/inventory/index', [
            'items' => $items,
            'filters' => ['q' => $q, 'status' => $status],
            'summary' => [
                'total' => InventoryItem::query()->count(),
                'low' => InventoryItem::query()->whereColumn('current_stock', '<=', 'reorder_level')->where('is_active', true)->count(),
                'inactive' => InventoryItem::query()->where('is_active', false)->count(),
            ],
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', InventoryItem::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('inventory_items', 'sku')->where(fn ($q) => $q->where('team_id', currentHotelId()))],
            'unit' => ['required', 'string', 'max:30'],
            'current_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = InventoryItem::create([
            ...$data,
            'current_stock' => $data['current_stock'] ?? 0,
            'reorder_level' => $data['reorder_level'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ((float) $item->current_stock > 0) {
            StockMovement::create([
                'team_id' => $item->team_id,
                'inventory_item_id' => $item->id,
                'type' => 'in',
                'quantity' => $item->current_stock,
                'balance_after' => $item->current_stock,
                'reason' => 'Opening stock',
                'created_by' => $request->user()?->id,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Inventory item created.')]);

        return back();
    }

    public function update(Request $request, string $currentTeam, string $inventoryItem): RedirectResponse
    {
        $item = InventoryItem::query()->findOrFail($inventoryItem);
        Gate::authorize('update', $item);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('inventory_items', 'sku')->where(fn ($q) => $q->where('team_id', currentHotelId()))->ignore($item->id)],
            'unit' => ['required', 'string', 'max:30'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $item->update([
            ...$data,
            'reorder_level' => $data['reorder_level'] ?? 0,
            'is_active' => $request->boolean('is_active', false),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Inventory item updated.')]);

        return back();
    }

    public function adjust(Request $request, string $currentTeam, string $inventoryItem): RedirectResponse
    {
        $item = InventoryItem::query()->findOrFail($inventoryItem);
        Gate::authorize('update', $item);

        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'out', 'adjustment', 'waste'])],
            'quantity' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($item, $data, $request): void {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $qty = (float) $data['quantity'];
            if ($data['type'] !== 'adjustment' && $qty <= 0) {
                abort(422, 'Quantity must be greater than zero.');
            }
            $delta = in_array($data['type'], ['out', 'waste'], true) ? -$qty : $qty;

            if ($data['type'] === 'adjustment') {
                // adjustment sets absolute stock
                $delta = round($qty - (float) $locked->current_stock, 3);
            }

            $balance = round((float) $locked->current_stock + $delta, 3);
            abort_if($balance < 0, 422, 'Stock cannot go below zero.');

            $locked->forceFill(['current_stock' => $balance])->save();

            StockMovement::create([
                'team_id' => $locked->team_id,
                'inventory_item_id' => $locked->id,
                'type' => $data['type'],
                'quantity' => round($delta, 3),
                'balance_after' => $balance,
                'reason' => $data['reason'] ?? null,
                'created_by' => $request->user()?->id,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Stock updated.')]);

        return back();
    }

    public function movements(string $currentTeam, string $inventoryItem): Response
    {
        $item = InventoryItem::query()->findOrFail($inventoryItem);
        Gate::authorize('view', $item);

        $movements = $item->movements()
            ->with('creator')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->id,
                'type' => $m->type,
                'quantity' => (float) $m->quantity,
                'balanceAfter' => $m->balance_after === null ? null : (float) $m->balance_after,
                'reason' => $m->reason,
                'createdBy' => $m->creator?->name,
                'createdAt' => $m->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('admin/inventory/movements', [
            'item' => $this->data($item),
            'movements' => $movements,
        ]);
    }

    public function destroy(string $currentTeam, string $inventoryItem): RedirectResponse
    {
        $item = InventoryItem::query()->findOrFail($inventoryItem);
        Gate::authorize('delete', $item);

        $item->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Inventory item deleted.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function data(InventoryItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'sku' => $item->sku,
            'unit' => $item->unit,
            'currentStock' => (float) $item->current_stock,
            'reorderLevel' => (float) $item->reorder_level,
            'unitCost' => $item->unit_cost === null ? null : (float) $item->unit_cost,
            'isActive' => $item->is_active,
            'isLowStock' => $item->isLowStock(),
            'notes' => $item->notes,
        ];
    }
}
