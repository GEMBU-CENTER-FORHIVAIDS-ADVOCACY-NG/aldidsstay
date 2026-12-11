<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMenuItemRequest;
use App\Models\InventoryItem;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MenuItemController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', MenuItem::class);

        return Inertia::render('admin/menu-items/index', [
            'items' => MenuItem::query()
                ->with('category')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (MenuItem $item) => $this->data($item)),
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', MenuItem::class);

        return Inertia::render('admin/menu-items/form', [
            'item' => null,
            'categories' => $this->categoryOptions(),
            'inventoryItems' => $this->inventoryOptions(),
        ]);
    }

    public function store(SaveMenuItemRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', MenuItem::class);

        $data = $request->safe()->only([
            'category_id', 'name', 'description', 'price', 'image_path',
            'is_available', 'track_stock', 'stock_quantity', 'low_stock_threshold',
            'inventory_item_id', 'inventory_consumption',
            'is_featured', 'dietary_tags', 'preparation_time', 'station', 'barcode',
        ]);
        $ingredients = collect($request->validated('ingredients', []))
            ->filter(fn ($row) => ! empty($row['inventory_item_id']) && ! empty($row['quantity']))
            ->values();
        // Keep legacy single-link in sync with first ingredient for backward compat.
        if ($ingredients->isNotEmpty()) {
            $data['inventory_item_id'] = (int) $ingredients[0]['inventory_item_id'];
            $data['inventory_consumption'] = (float) $ingredients[0]['quantity'];
        } else {
            $data['inventory_item_id'] = null;
            $data['inventory_consumption'] = null;
        }
        $item = MenuItem::create($data);
        $item->ingredients()->createMany($ingredients->map(fn ($r) => [
            'inventory_item_id' => (int) $r['inventory_item_id'],
            'quantity' => (float) $r['quantity'],
        ])->all());

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu item created.')]);

        return to_route('admin.menu-items.edit', [$currentTeam, $item->id]);
    }

    public function edit(string $currentTeam, string $item): Response
    {
        $model = MenuItem::query()->with('ingredients.inventoryItem')->findOrFail($item);
        Gate::authorize('view', $model);

        return Inertia::render('admin/menu-items/form', [
            'item' => $this->data($model),
            'categories' => $this->categoryOptions(),
            'inventoryItems' => $this->inventoryOptions(),
        ]);
    }

    public function update(SaveMenuItemRequest $request, string $currentTeam, string $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('update', $model);

        $data = $request->safe()->only([
            'category_id', 'name', 'description', 'price', 'image_path',
            'is_available', 'track_stock', 'stock_quantity', 'low_stock_threshold',
            'inventory_item_id', 'inventory_consumption',
            'is_featured', 'dietary_tags', 'preparation_time', 'station', 'barcode',
        ]);
        $ingredients = collect($request->validated('ingredients', []))
            ->filter(fn ($row) => ! empty($row['inventory_item_id']) && ! empty($row['quantity']))
            ->values();
        if ($ingredients->isNotEmpty()) {
            $data['inventory_item_id'] = (int) $ingredients[0]['inventory_item_id'];
            $data['inventory_consumption'] = (float) $ingredients[0]['quantity'];
        } else {
            $data['inventory_item_id'] = null;
            $data['inventory_consumption'] = null;
        }
        $model->update($data);
        $model->ingredients()->delete();
        $model->ingredients()->createMany($ingredients->map(fn ($r) => [
            'inventory_item_id' => (int) $r['inventory_item_id'],
            'quantity' => (float) $r['quantity'],
        ])->all());

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu item updated.')]);

        return to_route('admin.menu-items.edit', [$currentTeam, $model->id]);
    }

    public function destroy(string $currentTeam, string $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('delete', $model);

        abort_if($model->orderItems()->exists(), 422, 'This item is part of an order and cannot be deleted.');

        $model->delete();

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu item deleted.')]);

        return to_route('admin.menu-items.index', $currentTeam);
    }

    private function find(string $id): MenuItem
    {
        return MenuItem::query()->findOrFail($id);
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    private function categoryOptions(): array
    {
        return MenuCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (MenuCategory $category) => ['value' => $category->id, 'label' => $category->name])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: int, label: string, unit: string}>
     */
    private function inventoryOptions(): array
    {
        return InventoryItem::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit'])
            ->map(fn (InventoryItem $item) => ['value' => $item->id, 'label' => $item->name.' ('.$item->unit.')', 'unit' => $item->unit])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'slug' => $item->slug,
            'description' => $item->description,
            'price' => (float) $item->price,
            'imagePath' => $item->image_path,
            'imageUrl' => $item->imageUrl(),
            'isAvailable' => $item->is_available,
            'trackStock' => (bool) $item->track_stock,
            'stockQuantity' => $item->stock_quantity === null ? null : (float) $item->stock_quantity,
            'lowStockThreshold' => $item->low_stock_threshold === null ? null : (float) $item->low_stock_threshold,
            'isLowStock' => $item->isLowStock(),
            'inventoryItemId' => $item->inventory_item_id,
            'inventoryConsumption' => $item->inventory_consumption === null ? null : (float) $item->inventory_consumption,
            'ingredients' => $item->relationLoaded('ingredients')
                ? $item->ingredients->map(fn ($i) => [
                    'inventoryItemId' => $i->inventory_item_id,
                    'quantity' => (float) $i->quantity,
                    'name' => $i->inventoryItem?->name,
                    'unit' => $i->inventoryItem?->unit,
                ])->values()->all()
                : [],
            'isFeatured' => $item->is_featured,
            'dietaryTags' => $item->dietary_tags ?? [],
            'preparationTime' => $item->preparation_time,
            'station' => $item->station?->value ?? 'kitchen',
            'barcode' => $item->barcode,
            'categoryId' => $item->category_id,
            'category' => $item->category?->name,
        ];
    }
}
