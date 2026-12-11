<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    use ResolvesApiHotel;

    public function index(Request $request): JsonResponse
    {
        $this->hotel();

        $search = trim($request->string('search')->toString());
        $categorySlug = trim($request->string('category')->toString());
        $dietary = trim($request->string('dietary')->toString());
        $maxPrice = $request->input('max_price');

        $items = MenuItem::query()
            ->with('category')
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->when(config('hotel.menu.show_sold_out', true) === false, fn ($q) => $q->where('is_available', true))
            ->when($categorySlug !== '', fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $categorySlug)))
            ->when($dietary !== '', fn ($q) => $q->whereJsonContains('dietary_tags', $dietary))
            ->when(is_numeric($maxPrice) && (float) $maxPrice > 0, fn ($q) => $q->where('price', '<=', (float) $maxPrice))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%');
            }))
            ->orderBy(MenuCategory::query()
                ->select('sort_order')
                ->whereColumn('menu_categories.id', 'menu_items.category_id'))
            ->orderBy('name')
            ->get();

        $categories = $items
            ->groupBy('category_id')
            ->map(function ($categoryItems) {
                $category = $categoryItems->first()->category;

                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'items' => $categoryItems->map(fn (MenuItem $item) => $this->menuItemData($item))->values()->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'categories' => $categories,
                'categories_list' => MenuCategory::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug'])
                    ->map(fn (MenuCategory $category) => [
                        'id' => $category->id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                    ])->values()->all(),
            ],
        ]);
    }

    public function tables(): JsonResponse
    {
        $this->hotel();

        return response()->json([
            'data' => RestaurantTable::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'capacity', 'location'])
                ->map(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'location' => $table->location,
                ])->values()->all(),
        ]);
    }
}
