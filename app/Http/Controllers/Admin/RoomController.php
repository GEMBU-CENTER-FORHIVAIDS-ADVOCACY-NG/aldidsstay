<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoomRequest;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Housekeeping\HousekeepingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', Room::class);

        return Inertia::render('admin/rooms/index', [
            'rooms' => Room::query()
                ->with('roomType')
                ->orderBy('number')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Room $room) => $this->data($room)),
            'statuses' => collect(RoomStatus::cases())
                ->map(fn (RoomStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values()
                ->all(),
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', Room::class);

        return Inertia::render('admin/rooms/form', [
            'room' => null,
            'roomTypes' => $this->roomTypeOptions(),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function store(SaveRoomRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Room::class);

        $room = Room::create($request->safe()->only([
            'room_type_id', 'number', 'floor', 'status', 'notes',
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room created.')]);

        return to_route('admin.rooms.edit', [$currentTeam, $room->id]);
    }

    public function edit(string $currentTeam, string $room): Response
    {
        $model = $this->find($room);
        Gate::authorize('view', $model);

        return Inertia::render('admin/rooms/form', [
            'room' => $this->data($model),
            'roomTypes' => $this->roomTypeOptions(),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function update(SaveRoomRequest $request, string $currentTeam, string $room): RedirectResponse
    {
        $model = $this->find($room);
        Gate::authorize('update', $model);

        $model->update($request->safe()->only([
            'room_type_id', 'number', 'floor', 'status', 'notes',
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room updated.')]);

        return to_route('admin.rooms.edit', [$currentTeam, $model->id]);
    }

    public function updateStatus(Request $request, string $currentTeam, string $room): RedirectResponse
    {
        $model = $this->find($room);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'status' => ['required', Rule::enum(RoomStatus::class)],
        ]);

        $model->update(['status' => $data['status']]);

        if ($data['status'] === RoomStatus::Cleaning->value) {
            app(HousekeepingService::class)
                ->createForRoom($model, null, 'normal', $request->user());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room status updated.')]);

        return back();
    }

    public function destroy(string $currentTeam, string $room): RedirectResponse
    {
        $model = $this->find($room);
        Gate::authorize('delete', $model);

        abort_if($model->bookings()->exists(), 422, 'This room has bookings and cannot be deleted.');

        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room deleted.')]);

        return to_route('admin.rooms.index', $currentTeam);
    }

    private function find(string $id): Room
    {
        return Room::query()->findOrFail($id);
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    private function roomTypeOptions(): array
    {
        return RoomType::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (RoomType $type) => ['value' => $type->id, 'label' => $type->name])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(RoomStatus::cases())
            ->map(fn (RoomStatus $status) => ['value' => $status->value, 'label' => $status->label()])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Room $room): array
    {
        return [
            'id' => $room->id,
            'number' => $room->number,
            'floor' => $room->floor,
            'status' => $room->status->value,
            'notes' => $room->notes,
            'roomTypeId' => $room->room_type_id,
            'roomType' => $room->roomType?->name,
        ];
    }
}
