<?php

namespace App\Services\Housekeeping;

use App\Enums\HousekeepingStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HousekeepingService
{
    public function createForRoom(Room $room, ?Booking $booking = null, string $priority = 'normal', ?User $actor = null, bool $force = false): HousekeepingTask
    {
        if (! $force) {
            $existing = HousekeepingTask::query()
                ->where('room_id', $room->id)
                ->whereIn('status', [HousekeepingStatus::Pending->value, HousekeepingStatus::InProgress->value])
                ->first();

            if ($existing !== null) {
                if ($existing->assigned_to === null) {
                    $existing->forceFill([
                        'assigned_to' => $this->nextHousekeeperId((int) $room->team_id),
                    ])->save();
                }

                return $existing;
            }
        }

        return HousekeepingTask::create([
            'team_id' => $room->team_id,
            'room_id' => $room->id,
            'booking_id' => $booking?->id,
            'assigned_to' => $this->nextHousekeeperId((int) $room->team_id),
            'status' => HousekeepingStatus::Pending,
            'priority' => $priority,
            'due_at' => now()->addHours(4),
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * The housekeeper (Housekeeping-role member) with the fewest open
     * tasks, so check-out and daily rounds distribute evenly. Null when
     * the hotel has no housekeeper — managers then self-assign.
     */
    public function nextHousekeeperId(int $teamId): ?int
    {
        $hotel = Team::query()->find($teamId);

        if ($hotel === null) {
            return null;
        }

        $housekeepers = $hotel->members()
            ->wherePivot('role', TeamRole::Housekeeping->value)
            ->get();

        if ($housekeepers->isEmpty()) {
            return null;
        }

        $openCounts = HousekeepingTask::withoutHotelScope()
            ->where('team_id', $teamId)
            ->whereIn('assigned_to', $housekeepers->pluck('id'))
            ->whereIn('status', [HousekeepingStatus::Pending->value, HousekeepingStatus::InProgress->value])
            ->selectRaw('assigned_to, COUNT(*) as open_count')
            ->groupBy('assigned_to')
            ->pluck('open_count', 'assigned_to');

        return (int) $housekeepers
            ->sortBy(fn (User $user) => [(int) ($openCounts[$user->id] ?? 0), $user->id])
            ->first()->id;
    }

    /**
     * Daily round: every occupied or available room gets a cleaning task
     * (rooms already carrying an open task are skipped). Returns the
     * number of new tasks created.
     */
    public function createDailyTasksForHotel(Team $hotel): int
    {
        $created = 0;

        Room::query()
            ->where('team_id', $hotel->id)
            ->whereIn('status', [RoomStatus::Available->value, RoomStatus::Occupied->value])
            ->orderBy('number')
            ->each(function (Room $room) use (&$created): void {
                $task = $this->createForRoom($room, null, 'normal');

                if ($task->wasRecentlyCreated) {
                    $task->forceFill(['notes' => 'Daily cleaning round.'])->save();
                    $created++;
                }
            });

        return $created;
    }

    public function start(HousekeepingTask $task, User $actor): HousekeepingTask
    {
        if ($task->status !== HousekeepingStatus::Pending) {
            throw ValidationException::withMessages(['action' => 'Only pending tasks can be started.']);
        }

        $task->forceFill([
            'status' => HousekeepingStatus::InProgress,
            'started_at' => now(),
            'assigned_to' => $task->assigned_to ?? $actor->id,
        ])->save();

        return $task;
    }

    public function complete(HousekeepingTask $task, User $actor): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $actor): HousekeepingTask {
            if (! in_array($task->status, [HousekeepingStatus::Pending, HousekeepingStatus::InProgress], true)) {
                throw ValidationException::withMessages(['action' => 'This task is already closed.']);
            }

            $task->forceFill([
                'status' => HousekeepingStatus::Completed,
                'completed_at' => now(),
                'assigned_to' => $task->assigned_to ?? $actor->id,
            ])->save();

            $task->room?->update(['status' => RoomStatus::Available]);

            return $task;
        });
    }

    public function inspect(HousekeepingTask $task): HousekeepingTask
    {
        if ($task->status !== HousekeepingStatus::Completed) {
            throw ValidationException::withMessages(['action' => 'Only completed tasks can be inspected.']);
        }

        $task->forceFill(['status' => HousekeepingStatus::Inspected])->save();

        return $task;
    }

    public function cancel(HousekeepingTask $task): HousekeepingTask
    {
        if ($task->status === HousekeepingStatus::Completed) {
            throw ValidationException::withMessages(['action' => 'Completed tasks cannot be cancelled.']);
        }

        $task->forceFill(['status' => HousekeepingStatus::Cancelled])->save();

        return $task;
    }

    /** @throws ValidationException */
    public function assign(HousekeepingTask $task, int $userId): HousekeepingTask
    {
        $task->forceFill(['assigned_to' => $userId])->save();

        return $task;
    }
}
