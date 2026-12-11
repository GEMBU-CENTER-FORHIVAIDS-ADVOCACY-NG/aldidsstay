<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMenuCategoryRequest;
use App\Models\MenuCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MenuCategoryController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', MenuCategory::class);

        return Inertia::render('admin/menu-categories/index', [
            'categories' => MenuCategory::query()
                ->withCount('items')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (MenuCategory $category) => $this->data($category)),
        ]);
    }

    public function reorder(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', MenuCategory::class);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', Rule::exists('menu_categories', 'id')->where('team_id', currentHotelId())],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data['ids'] as $index => $id) {
                MenuCategory::query()->whereKey($id)->update(['sort_order' => ($index + 1) * 10]);
            }
        });

        Cache::forget(hotelCacheKey('menu:categories-list'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category order saved.')]);

        return back();
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', MenuCategory::class);

        return Inertia::render('admin/menu-categories/form', ['category' => null]);
    }

    public function store(SaveMenuCategoryRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', MenuCategory::class);

        $category = MenuCategory::create($request->safe()->only([
            'name', 'description', 'sort_order', 'is_active',
        ]));

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu category created.')]);

        return to_route('admin.menu-categories.edit', [$currentTeam, $category->id]);
    }

    public function edit(string $currentTeam, string $category): Response
    {
        $model = $this->find($category);
        Gate::authorize('view', $model);

        return Inertia::render('admin/menu-categories/form', ['category' => $this->data($model)]);
    }

    public function update(SaveMenuCategoryRequest $request, string $currentTeam, string $category): RedirectResponse
    {
        $model = $this->find($category);
        Gate::authorize('update', $model);

        $model->update($request->safe()->only([
            'name', 'description', 'sort_order', 'is_active',
        ]));

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu category updated.')]);

        return to_route('admin.menu-categories.edit', [$currentTeam, $model->id]);
    }

    public function destroy(string $currentTeam, string $category): RedirectResponse
    {
        $model = $this->find($category);
        Gate::authorize('delete', $model);

        abort_if($model->items()->exists(), 422, 'Move or delete this category\'s items first.');

        $model->delete();

        Cache::forget(hotelCacheKey('menu:categories-list'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Menu category deleted.')]);

        return to_route('admin.menu-categories.index', $currentTeam);
    }

    private function find(string $id): MenuCategory
    {
        return MenuCategory::query()->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(MenuCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'sortOrder' => $category->sort_order,
            'isActive' => $category->is_active,
            'itemsCount' => $category->items_count ?? $category->items()->count(),
        ];
    }
}
