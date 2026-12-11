<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoomTypeRequest;
use App\Models\RoomType;
use App\Support\HotelStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoomTypeController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', RoomType::class);

        return Inertia::render('admin/room-types/index', [
            'roomTypes' => RoomType::query()
                ->withCount('rooms')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (RoomType $type) => $this->data($type)),
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', RoomType::class);

        return Inertia::render('admin/room-types/form', ['roomType' => null]);
    }

    public function store(SaveRoomTypeRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', RoomType::class);

        $type = RoomType::create($request->safe()->only([
            'name', 'description', 'base_price', 'capacity', 'bed_type',
            'size', 'amenities', 'is_active',
        ]));

        $this->storeImage($request, $type);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room type created.')]);

        return to_route('admin.room-types.edit', [$currentTeam, $type->id]);
    }

    public function edit(string $currentTeam, string $roomType): Response
    {
        $type = $this->find($roomType);
        Gate::authorize('view', $type);

        return Inertia::render('admin/room-types/form', ['roomType' => $this->data($type)]);
    }

    public function update(SaveRoomTypeRequest $request, string $currentTeam, string $roomType): RedirectResponse
    {
        $type = $this->find($roomType);
        Gate::authorize('update', $type);

        $type->update($request->safe()->only([
            'name', 'description', 'base_price', 'capacity', 'bed_type',
            'size', 'amenities', 'is_active',
        ]));

        $this->storeImage($request, $type);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room type updated.')]);

        return to_route('admin.room-types.edit', [$currentTeam, $type->id]);
    }

    public function destroy(string $currentTeam, string $roomType): RedirectResponse
    {
        $type = $this->find($roomType);
        Gate::authorize('delete', $type);

        abort_if($type->rooms()->exists(), 422, 'Move or delete this type\'s rooms first.');

        $type->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room type deleted.')]);

        return to_route('admin.room-types.index', $currentTeam);
    }

    private function find(string $id): RoomType
    {
        return RoomType::query()->findOrFail($id);
    }

    private function storeImage(SaveRoomTypeRequest $request, RoomType $type): void
    {
        if (! $request->hasFile('image')) {
            return;
        }

        $path = $request->file('image')->store(HotelStorage::path('rooms'), 'public');

        $type->images()->create([
            'path' => $path,
            'sort_order' => ($type->images()->max('sort_order') ?? -1) + 1,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(RoomType $type): array
    {
        return [
            'id' => $type->id,
            'name' => $type->name,
            'slug' => $type->slug,
            'description' => $type->description,
            'basePrice' => (float) $type->base_price,
            'capacity' => $type->capacity,
            'bedType' => $type->bed_type,
            'size' => $type->size,
            'amenities' => $type->amenities ?? [],
            'isActive' => $type->is_active,
            'roomsCount' => $type->rooms_count ?? $type->rooms()->count(),
        ];
    }
}
