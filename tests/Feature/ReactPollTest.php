<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReactPollTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Poll Hotel',
            'slug' => 'poll-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);

        $type = RoomType::factory()->create(['team_id' => $this->hotel->id]);
        Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'number' => '101',
        ]);

        config([
            'services.aldidsstay_sync.base_url' => 'https://online.test/api/v1',
            'services.aldidsstay_sync.api_key' => 'ask_test_key',
        ]);

        // Freeze inside a minute/window so the once-per-window locks and
        // the due-schedule checks are deterministic.
        Carbon::setTestNow(Carbon::now()->startOfMinute()->addSeconds(5));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        hotelContext()->clear();

        parent::tearDown();
    }

    private function url(): string
    {
        return route('admin.react-poll', $this->hotel->slug);
    }

    private function fakeOnlineApi(bool $withBooking = false): void
    {
        Http::fake(function (HttpRequest $request) use ($withBooking) {
            if ($withBooking && str_contains($request->url(), '/bookings')) {
                return Http::response([
                    'data' => [[
                        'reference' => 'HTL-POLL-1',
                        'status' => 'confirmed',
                        'check_in' => '2026-12-24',
                        'check_out' => '2026-12-26',
                        'adults' => 2,
                        'children' => 0,
                        'room' => ['id' => 999, 'number' => '101', 'floor' => '1'],
                        'guest' => ['name' => 'Poll Guest', 'email' => 'poll-guest@example.com', 'phone' => '08010000000'],
                        'subtotal' => 100000,
                        'discount' => 0,
                        'promo_code' => null,
                        'tax' => 0,
                        'service_charge' => 0,
                        'total' => 100000,
                        'deposit_paid' => 0,
                        'notes' => null,
                        'source' => 'online',
                        'created_at' => '2026-12-11T09:00:00+00:00',
                        'updated_at' => '2026-12-11T10:00:00+00:00',
                        'payments' => [],
                    ]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ]);
            }

            return Http::response(['data' => []]);
        });
    }

    public function test_poll_syncs_online_booking_and_reports_change(): void
    {
        $this->fakeOnlineApi(withBooking: true);

        $this->actingAs($this->owner)
            ->postJson($this->url())
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('ran.sync', true);

        $this->assertDatabaseHas('bookings', [
            'team_id' => $this->hotel->id,
            'reference' => 'HTL-POLL-1',
            'status' => 'confirmed',
        ]);
    }

    public function test_second_poll_in_same_window_skips_sync(): void
    {
        $this->fakeOnlineApi();

        $this->actingAs($this->owner)
            ->postJson($this->url())
            ->assertOk()
            ->assertJsonPath('changed', false)
            ->assertJsonPath('ran.sync', true);

        $this->actingAs($this->owner)
            ->postJson($this->url())
            ->assertOk()
            ->assertJsonPath('ran.sync', false);
    }

    public function test_guests_cannot_poll(): void
    {
        $this->post($this->url())->assertRedirect();
    }

    public function test_non_members_cannot_poll(): void
    {
        $otherHotel = Team::factory()->create();
        $outsider = User::factory()->create();
        $outsider->teams()->attach($otherHotel, ['role' => TeamRole::Owner->value]);

        $this->actingAs($outsider)
            ->postJson($this->url())
            ->assertForbidden();
    }
}
