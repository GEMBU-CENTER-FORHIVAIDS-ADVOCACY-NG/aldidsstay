<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RestaurantTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RestaurantTableController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', RestaurantTable::class);

        return Inertia::render('admin/restaurant-tables/index', [
            'tables' => RestaurantTable::query()
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'location' => $table->location,
                    'isActive' => $table->is_active,
                ]),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', RestaurantTable::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'location' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        RestaurantTable::create(['is_active' => (bool) ($data['is_active'] ?? true)] + $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Table created.')]);

        return back();
    }

    public function update(Request $request, string $currentTeam, string $restaurantTable): RedirectResponse
    {
        $table = RestaurantTable::query()->findOrFail($restaurantTable);
        Gate::authorize('update', $table);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'location' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $table->update(['is_active' => (bool) ($data['is_active'] ?? false)] + $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Table updated.')]);

        return back();
    }

    public function destroy(string $currentTeam, string $restaurantTable): RedirectResponse
    {
        $table = RestaurantTable::query()->findOrFail($restaurantTable);
        Gate::authorize('delete', $table);
        $table->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Table deleted.')]);

        return back();
    }
}
