<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\HousekeepingStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Jobs\CreateDailyCleaningTasks;
use App\Models\Booking;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['name' => 'Housekeeping Hotel', 'slug' => 'housekeeping-hotel']);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
        hotelContext()->set($this->hotel);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_checkout_creates_a_cleaning_task_and_completing_it_frees_the_room(): void
    {
        $room = $this->room('201', RoomStatus::Occupied);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDay(),
            'check_out' => today()->addDay(),
            'total' => 50000,
            'subtotal' => 50000,
            'deposit_paid' => 50000,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.check-out', [$this->hotel->slug, $booking->id]))
            ->assertRedirect();

        $task = HousekeepingTask::firstOrFail();
        $this->assertSame($room->id, $task->room_id);
        $this->assertSame(HousekeepingStatus::Pending, $task->status);
        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);

        $this->actingAs($this->owner)
            ->post(route('admin.housekeeping.status', [$this->hotel->slug, $task->id]), ['action' => 'complete'])
            ->assertRedirect();

        $this->assertSame(HousekeepingStatus::Completed, $task->fresh()->status);
        $this->assertSame(RoomStatus::Available, $room->fresh()->status);
    }

    public function test_staff_can_create_assign_and_inspect_tasks(): void
    {
        $room = $this->room('202', RoomStatus::Cleaning);

        $this->actingAs($this->owner)
            ->post(route('admin.housekeeping.store', $this->hotel->slug), [
                'room_id' => $room->id,
                'priority' => 'high',
                'assigned_to' => $this->owner->id,
                'notes' => 'Deep clean',
            ])->assertRedirect();

        $task = HousekeepingTask::firstOrFail();

        $this->actingAs($this->owner)
            ->get(route('admin.housekeeping.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/housekeeping/index')
                ->has('tasks.data', 1)
                ->where('tasks.data.0.room', '202'));

        $this->actingAs($this->owner)
            ->post(route('admin.housekeeping.status', [$this->hotel->slug, $task->id]), ['action' => 'start'])
            ->assertRedirect();
        $this->assertSame(HousekeepingStatus::InProgress, $task->fresh()->status);

        $this->actingAs($this->owner)
            ->post(route('admin.housekeeping.status', [$this->hotel->slug, $task->id]), ['action' => 'inspect'])
            ->assertSessionHasErrors('action');
    }

    public function test_checkout_auto_assigns_cleaning_task_to_least_loaded_housekeeper(): void
    {
        $keeperA = User::factory()->create(['name' => 'Keeper A']);
        $keeperA->teams()->attach($this->hotel, ['role' => TeamRole::Housekeeping->value]);
        $keeperB = User::factory()->create(['name' => 'Keeper B']);
        $keeperB->teams()->attach($this->hotel, ['role' => TeamRole::Housekeeping->value]);

        $busyRoom = $this->room('301', RoomStatus::Cleaning);
        HousekeepingTask::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $busyRoom->id,
            'assigned_to' => $keeperA->id,
            'status' => HousekeepingStatus::Pending,
        ]);

        $room = $this->room('302', RoomStatus::Occupied);
        $booking = Booking::factory()->create([
            'team_id' => $this->hotel->id,
            'room_id' => $room->id,
            'status' => BookingStatus::CheckedIn,
            'check_in' => today()->subDay(),
            'check_out' => today()->addDay(),
            'total' => 50000,
            'subtotal' => 50000,
            'deposit_paid' => 50000,
        ]);

        $this->actingAs($this->owner)
            ->post(route('admin.bookings.check-out', [$this->hotel->slug, $booking->id]))
            ->assertRedirect();

        $task = HousekeepingTask::query()->where('room_id', $room->id)->firstOrFail();
        $this->assertSame($keeperB->id, $task->assigned_to);
    }

    public function test_daily_cleaning_round_covers_occupied_and_available_rooms_once(): void
    {
        $keeper = User::factory()->create(['name' => 'Daily Keeper']);
        $keeper->teams()->attach($this->hotel, ['role' => TeamRole::Housekeeping->value]);

        $available = $this->room('401', RoomStatus::Available);
        $occupied = $this->room('402', RoomStatus::Occupied);
        $maintenance = $this->room('403', RoomStatus::Maintenance);
        $alreadyOpen = $this->room('404', RoomStatus::Occupied);
        HousekeepingTask::create([
            'team_id' => $this->hotel->id,
            'room_id' => $alreadyOpen->id,
            'status' => HousekeepingStatus::Pending,
            'priority' => 'normal',
        ]);

        hotelContext()->clear();
        (new CreateDailyCleaningTasks)->handle();
        hotelContext()->set($this->hotel);

        $this->assertDatabaseHas('housekeeping_tasks', [
            'team_id' => $this->hotel->id,
            'room_id' => $available->id,
            'assigned_to' => $keeper->id,
            'notes' => 'Daily cleaning round.',
        ]);
        $this->assertDatabaseHas('housekeeping_tasks', [
            'team_id' => $this->hotel->id,
            'room_id' => $occupied->id,
            'assigned_to' => $keeper->id,
        ]);
        $this->assertSame(0, HousekeepingTask::query()->where('room_id', $maintenance->id)->count());
        $this->assertSame(1, HousekeepingTask::query()->where('room_id', $alreadyOpen->id)->count());

        // Second run the same day does not duplicate tasks.
        hotelContext()->clear();
        (new CreateDailyCleaningTasks)->handle();
        hotelContext()->set($this->hotel);
        $this->assertSame(3, HousekeepingTask::query()->where('team_id', $this->hotel->id)->count());
    }

    private function room(string $number, RoomStatus $status): Room
    {
        hotelContext()->set($this->hotel);
        $type = RoomType::factory()->create(['team_id' => $this->hotel->id]);

        return Room::create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'number' => $number,
            'floor' => '2',
            'status' => $status,
        ]);
    }
}
