<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\EnsureHotelApiKey;
use App\Models\Room;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogPushTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create([
            'name' => 'Push Hotel',
            'slug' => 'push-hotel',
            'is_public' => true,
            'status' => 'active',
        ]);
        hotelContext()->set($this->hotel);

        $this->type = RoomType::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Standard Room',
            'slug' => 'standard-room',
            'base_price' => 50000,
            'capacity' => 2,
        ]);
        Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $this->type->id,
            'number' => '101',
        ]);

        Setting::withoutHotelScope()->updateOrCreate(
            ['team_id' => $this->hotel->id, 'key' => EnsureHotelApiKey::SETTING_KEY],
            ['value' => hash('sha256', 'ask_push_key')],
        );

        config([
            'services.aldidsstay_sync.base_url' => 'https://online.test/api/v1',
            'services.aldidsstay_sync.api_key' => 'ask_push_key',
        ]);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_room_type_upsert_creates_updates_and_ignores_stale(): void
    {
        $url = '/api/v1/admin/hotels/push-hotel/room-types';
        $payload = [
            'slug' => 'deluxe-push',
            'name' => 'Deluxe Push',
            'description' => 'New type from offline',
            'base_price' => 75000,
            'capacity' => 3,
            'bed_type' => 'King',
            'size' => 30,
            'amenities' => ['wifi'],
            'is_active' => true,
            'updated_at' => now()->toIso8601String(),
        ];

        $this->postJson($url, $payload, ['X-Api-Key' => 'ask_push_key'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'deluxe-push')
            ->assertJsonPath('data.base_price', 75000);

        $this->postJson($url, array_merge($payload, [
            'name' => 'Deluxe Push Renamed',
            'base_price' => 80000,
            'updated_at' => now()->addMinute()->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Deluxe Push Renamed');

        // The slug trait regenerates the slug when the name changes.
        $this->assertSame(1, RoomType::query()->where('slug', 'deluxe-push-renamed')->count());

        $this->postJson($url, array_merge($payload, [
            'slug' => 'deluxe-push-renamed',
            'updated_at' => now()->subMinutes(5)->toIso8601String(),
        ]), ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Deluxe Push Renamed');
    }

    public function test_room_upsert_by_number_and_missing_type_rejected(): void
    {
        $url = '/api/v1/admin/hotels/push-hotel/rooms';

        $this->postJson($url, [
            'number' => '201',
            'room_type_slug' => 'standard-room',
            'floor' => '2',
            'status' => 'available',
            'updated_at' => now()->toIso8601String(),
        ], ['X-Api-Key' => 'ask_push_key'])
            ->assertCreated()
            ->assertJsonPath('data.number', '201')
            ->assertJsonPath('data.room_type_slug', 'standard-room');

        $this->postJson($url, [
            'number' => '202',
            'room_type_slug' => 'nope-type',
        ], ['X-Api-Key' => 'ask_push_key'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_slug']);
    }

    public function test_rate_upsert_and_rates_listing(): void
    {
        $url = '/api/v1/admin/hotels/push-hotel/rates';
        $startsOn = now()->addDays(5)->toDateString();

        $this->postJson($url, [
            'room_type_slug' => 'standard-room',
            'starts_on' => $startsOn,
            'ends_on' => now()->addDays(7)->toDateString(),
            'nightly_rate' => 60000,
            'label' => 'Festive',
            'updated_at' => now()->toIso8601String(),
        ], ['X-Api-Key' => 'ask_push_key'])
            ->assertCreated()
            ->assertJsonPath('data.nightly_rate', 60000);

        $this->postJson($url, [
            'room_type_slug' => 'standard-room',
            'starts_on' => $startsOn,
            'ends_on' => now()->addDays(8)->toDateString(),
            'nightly_rate' => 65000,
            'label' => 'Festive',
            'updated_at' => now()->addMinute()->toIso8601String(),
        ], ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonPath('data.nightly_rate', 65000);

        $this->assertSame(1, RoomRateOverride::query()->whereDate('starts_on', $startsOn)->count());

        $this->getJson($url, ['X-Api-Key' => 'ask_push_key'])
            ->assertOk()
            ->assertJsonFragment(['room_type_slug' => 'standard-room', 'nightly_rate' => 65000]);
    }

    public function test_push_command_pushes_new_type_room_and_rate(): void
    {
        $type = RoomType::factory()->create([
            'team_id' => $this->hotel->id,
            'name' => 'Local Type',
            'slug' => 'local-type',
            'base_price' => 40000,
        ]);
        $room = Room::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'number' => '301',
        ]);
        $rate = RoomRateOverride::factory()->create([
            'team_id' => $this->hotel->id,
            'room_type_id' => $type->id,
            'starts_on' => now()->addDays(5)->toDateString(),
            'ends_on' => now()->addDays(7)->toDateString(),
            'nightly_rate' => 45000,
            'label' => 'Local festive',
        ]);

        Http::fake(fn () => Http::response(['data' => []], 201));

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        $this->assertNotNull($type->fresh()->pushed_online_at);
        $this->assertNotNull($room->fresh()->pushed_online_at);
        $this->assertNotNull($rate->fresh()->pushed_online_at);

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/room-types')
            && $request->data()['slug'] === 'local-type');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/rooms')
            && ($request->data()['number'] ?? null) === '301'
            && $request->data()['room_type_slug'] === 'local-type');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/rates')
            && $request->data()['room_type_slug'] === 'local-type'
            && (float) $request->data()['nightly_rate'] === 45000.0);
    }

    public function test_push_command_skips_catalog_pulled_from_online(): void
    {
        foreach (['room_types', 'rooms', 'room_rate_overrides'] as $table) {
            DB::table($table)->where('team_id', $this->hotel->id)
                ->update(['synced_from_online_at' => now(), 'pushed_online_at' => now()]);
        }

        Http::fake();

        $this->artisan('sync:push', ['--hotel' => 'push-hotel'])->assertExitCode(0);

        Http::assertNothingSent();
    }
}
