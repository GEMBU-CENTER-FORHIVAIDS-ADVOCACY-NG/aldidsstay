<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HousekeepingStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Services\Housekeeping\HousekeepingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HousekeepingController extends Controller
{
    public function __construct(private readonly HousekeepingService $housekeeping) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', HousekeepingTask::class);

        $isHousekeeper = currentHotel() !== null
            && $request->user()?->teamRole(currentHotel()) === TeamRole::Housekeeping;

        $tasks = HousekeepingTask::query()
            ->with(['room.roomType', 'booking', 'assignee'])
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->when(
                $isHousekeeper && $request->string('status')->toString() === '',
                fn ($query) => $query->whereIn('status', [
                    HousekeepingStatus::Pending->value,
                    HousekeepingStatus::InProgress->value,
                ]),
            )
            ->when($request->string('room_id')->toString(), fn ($query, string $roomId) => $query->where('room_id', $roomId))
            ->orderByRaw("CASE WHEN status IN ('pending','in_progress') THEN 0 ELSE 1 END")
            ->orderBy('due_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (HousekeepingTask $task) => $this->data($task));

        return Inertia::render('admin/housekeeping/index', [
            'tasks' => $tasks,
            'statuses' => collect(HousekeepingStatus::cases())
                ->map(fn (HousekeepingStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values()->all(),
            'rooms' => Room::query()
                ->with('roomType')
                ->orderBy('number')
                ->get()
                ->map(fn (Room $room) => [
                    'id' => $room->id,
                    'label' => $room->number.' · '.($room->roomType?->name ?? 'Room').' · '.$room->status->value,
                ])->values()->all(),
            'staff' => currentHotel()?->members()
                ->orderBy('name')
                ->get(['users.id', 'users.name'])
                ->map(fn ($user) => ['id' => $user->id, 'label' => $user->name])
                ->values()->all() ?? [],
            'filters' => [
                'status' => $request->string('status')->toString(),
            ],
            'summary' => [
                'pending' => HousekeepingTask::query()->where('status', HousekeepingStatus::Pending->value)->count(),
                'inProgress' => HousekeepingTask::query()->where('status', HousekeepingStatus::InProgress->value)->count(),
                'completedToday' => HousekeepingTask::query()
                    ->whereIn('status', [HousekeepingStatus::Completed->value, HousekeepingStatus::Inspected->value])
                    ->whereDate('completed_at', today())
                    ->count(),
            ],
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', HousekeepingTask::class);

        $data = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', currentHotelId())],
        ]);

        $room = Room::query()->findOrFail($data['room_id']);
        $task = $this->housekeeping->createForRoom($room, null, $data['priority'] ?? 'normal', $request->user(), true);
        $task->forceFill([
            'notes' => $data['notes'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? null,
        ])->save();

        $room->update(['status' => RoomStatus::Cleaning]);

        $this->audit($request, $task, 'housekeeping.created', 'Created a cleaning task for room '.$room->number.($room->roomType ? ' ('.$room->roomType->name.')' : ''));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cleaning task created.')]);

        return back();
    }

    public function updateStatus(Request $request, string $currentTeam, string $task): RedirectResponse
    {
        $model = HousekeepingTask::query()->findOrFail($task);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'start', 'complete', 'inspect', 'cancel'])],
            'assigned_to' => ['nullable', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', currentHotelId())],
        ]);

        match ($data['action']) {
            'assign' => $this->housekeeping->assign($model, (int) ($data['assigned_to'] ?? $request->user()->id)),
            'start' => $this->housekeeping->start($model, $request->user()),
            'complete' => $this->housekeeping->complete($model, $request->user()),
            'inspect' => $this->housekeeping->inspect($model),
            default => $this->housekeeping->cancel($model),
        };

        $this->audit($request, $model, 'housekeeping.'.$data['action'], 'Housekeeping task for room '.$model->room?->number.' moved to '.$model->fresh()->status->label().'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Housekeeping task updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $task): RedirectResponse
    {
        $model = HousekeepingTask::query()->findOrFail($task);
        Gate::authorize('delete', $model);

        $this->audit($request, $model, 'housekeeping.deleted', 'Deleted a cleaning task for room '.$model->room?->number.'.');
        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task deleted.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function data(HousekeepingTask $task): array
    {
        return [
            'id' => $task->id,
            'room' => $task->room?->number,
            'roomType' => $task->room?->roomType?->name,
            'roomStatus' => $task->room?->status?->value,
            'bookingReference' => $task->booking?->reference,
            'assignedTo' => $task->assignee?->name,
            'assignedToId' => $task->assigned_to,
            'status' => $task->status->value,
            'statusLabel' => $task->status->label(),
            'priority' => $task->priority,
            'notes' => $task->notes,
            'dueAt' => $task->due_at?->toDayDateTimeString(),
            'completedAt' => $task->completed_at?->toDayDateTimeString(),
        ];
    }

    private function audit(Request $request, HousekeepingTask $task, string $action, string $description): void
    {
        AuditLog::create([
            'team_id' => $task->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => ['housekeeping_task_id' => $task->id],
            'ip' => $request->ip(),
        ]);
    }
}
