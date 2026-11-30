<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMenuItemRequest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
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
                ->get()
                ->map(fn (MenuItem $item) => $this->data($item)),
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', MenuItem::class);

        return Inertia::render('admin/menu-items/form', [
            'item' => null,
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function store(SaveMenuItemRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', MenuItem::class);

        $item = MenuItem::create($request->safe()->only([
            'category_id', 'name', 'description', 'price', 'image_path',
            'is_available', 'is_featured', 'dietary_tags', 'preparation_time',
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu item created.')]);

        return to_route('admin.menu-items.edit', [$currentTeam, $item->id]);
    }

    public function edit(string $currentTeam, string $item): Response
    {
        $model = $this->find($item);
        Gate::authorize('view', $model);

        return Inertia::render('admin/menu-items/form', [
            'item' => $this->data($model),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function update(SaveMenuItemRequest $request, string $currentTeam, string $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('update', $model);

        $model->update($request->safe()->only([
            'category_id', 'name', 'description', 'price', 'image_path',
            'is_available', 'is_featured', 'dietary_tags', 'preparation_time',
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu item updated.')]);

        return to_route('admin.menu-items.edit', [$currentTeam, $model->id]);
    }

    public function destroy(string $currentTeam, string $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('delete', $model);

        abort_if($model->orderItems()->exists(), 422, 'This item is part of an order and cannot be deleted.');

        $model->delete();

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
            'isFeatured' => $item->is_featured,
            'dietaryTags' => $item->dietary_tags ?? [],
            'preparationTime' => $item->preparation_time,
            'categoryId' => $item->category_id,
            'category' => $item->category?->name,
        ];
    }
}
