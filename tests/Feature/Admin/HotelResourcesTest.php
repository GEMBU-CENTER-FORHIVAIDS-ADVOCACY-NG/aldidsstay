<?php

namespace Tests\Feature\Admin;

use App\Enums\TeamRole;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HotelResourcesTest extends TestCase
{
    use RefreshDatabase;

    private Team $hotel;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Team::factory()->create(['name' => 'Resources Hotel']);
        $this->owner = User::factory()->create();
        $this->owner->teams()->attach($this->hotel, ['role' => TeamRole::Owner->value]);
    }

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_owner_can_manage_room_types(): void
    {
        $this->actingAs($this->owner)
            ->get(route('admin.room-types.index', $this->hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/room-types/index'));

        $this->actingAs($this->owner)
            ->post(route('admin.room-types.store', $this->hotel->slug), [
                'name' => 'Deluxe Suite',
                'description' => 'A spacious suite.',
                'base_price' => 125000,
                'capacity' => 4,
                'bed_type' => 'King',
                'size' => 42,
                'amenities' => 'Wi-Fi, Breakfast',
                'is_active' => true,
            ])
            ->assertRedirect();

        $type = RoomType::query()->where('name', 'Deluxe Suite')->firstOrFail();

        $this->assertSame('deluxe-suite', $type->slug);
        $this->assertSame(['Wi-Fi', 'Breakfast'], $type->amenities);

        $this->actingAs($this->owner)
            ->put(route('admin.room-types.update', [$this->hotel->slug, $type->id]), [
                'name' => 'Premier Suite',
                'base_price' => 150000,
                'capacity' => 4,
                'is_active' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('room_types', [
            'id' => $type->id,
            'name' => 'Premier Suite',
            'slug' => 'premier-suite',
            'is_active' => false,
        ]);

        $this->actingAs($this->owner)
            ->delete(route('admin.room-types.destroy', [$this->hotel->slug, $type->id]))
            ->assertRedirect(route('admin.room-types.index', $this->hotel->slug));

        $this->assertDatabaseMissing('room_types', ['id' => $type->id]);
    }

    public function test_a_room_type_with_rooms_cannot_be_deleted(): void
    {
        hotelContext()->set($this->hotel);
        $type = RoomType::factory()->create();
        Room::factory()->create(['room_type_id' => $type->id]);

        $this->actingAs($this->owner)
            ->delete(route('admin.room-types.destroy', [$this->hotel->slug, $type->id]))
            ->assertStatus(422);

        $this->assertDatabaseHas('room_types', ['id' => $type->id]);
    }

    public function test_owner_can_manage_rooms(): void
    {
        hotelContext()->set($this->hotel);
        $type = RoomType::factory()->create(['name' => 'Standard Room']);

        $this->actingAs($this->owner)
            ->post(route('admin.rooms.store', $this->hotel->slug), [
                'room_type_id' => $type->id,
                'number' => 'A-101',
                'floor' => '1',
                'status' => 'available',
                'notes' => 'Quiet corner room.',
            ])
            ->assertSessionHasNoErrors();

        $room = Room::query()->where('number', 'A-101')->firstOrFail();

        $this->actingAs($this->owner)
            ->put(route('admin.rooms.update', [$this->hotel->slug, $room->id]), [
                'room_type_id' => $type->id,
                'number' => 'A-102',
                'floor' => '1',
                'status' => 'cleaning',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('rooms', [
            'id' => $room->id,
            'number' => 'A-102',
            'status' => 'cleaning',
        ]);

        $this->actingAs($this->owner)
            ->delete(route('admin.rooms.destroy', [$this->hotel->slug, $room->id]))
            ->assertRedirect(route('admin.rooms.index', $this->hotel->slug));

        $this->assertDatabaseMissing('rooms', ['id' => $room->id]);
    }

    public function test_room_creation_rejects_a_room_type_from_another_hotel(): void
    {
        $otherHotel = Team::factory()->create();
        hotelContext()->set($otherHotel);
        $foreignType = RoomType::factory()->create();

        $this->actingAs($this->owner)
            ->post(route('admin.rooms.store', $this->hotel->slug), [
                'room_type_id' => $foreignType->id,
                'number' => 'B-101',
                'status' => 'available',
            ])
            ->assertSessionHasErrors('room_type_id');
    }

    public function test_owner_can_upload_images_to_a_room_type_gallery(): void
    {
        hotelContext()->set($this->hotel);
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('admin.room-types.store', $this->hotel->slug), [
                'name' => 'Garden Suite',
                'base_price' => 125000,
                'capacity' => 2,
                'is_active' => true,
                'image' => UploadedFile::fake()->image('garden-suite.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $type = RoomType::query()->where('name', 'Garden Suite')->firstOrFail();
        $image = RoomImage::query()->where('room_type_id', $type->id)->firstOrFail();

        $this->assertSame($this->hotel->id, $image->team_id);
        $this->assertStringStartsWith('hotels/'.$this->hotel->id.'/rooms/', $image->path);
        Storage::disk('public')->assertExists($image->path);

        $this->actingAs($this->owner)
            ->put(route('admin.room-types.update', [$this->hotel->slug, $type->id]), [
                'name' => 'Garden Suite',
                'base_price' => 125000,
                'capacity' => 2,
                'is_active' => true,
                'image' => UploadedFile::fake()->image('garden-suite-interior.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, RoomImage::query()->where('room_type_id', $type->id)->count());
        $newImage = RoomImage::query()
            ->where('room_type_id', $type->id)
            ->orderByDesc('sort_order')
            ->firstOrFail();
        Storage::disk('public')->assertExists($newImage->path);
    }

    public function test_room_creation_rejects_room_image_uploads(): void
    {
        hotelContext()->set($this->hotel);
        $type = RoomType::factory()->create();
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('admin.rooms.store', $this->hotel->slug), [
                'room_type_id' => $type->id,
                'number' => 'A-103',
                'status' => 'available',
                'image' => UploadedFile::fake()->image('room.jpg'),
            ])
            ->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('rooms', ['number' => 'A-103']);
        $this->assertDatabaseMissing('room_images', ['room_type_id' => $type->id]);
    }

    public function test_owner_can_manage_menu_categories(): void
    {
        $this->actingAs($this->owner)
            ->post(route('admin.menu-categories.store', $this->hotel->slug), [
                'name' => 'Small Chops',
                'description' => 'Starters and snacks.',
                'sort_order' => 2,
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors();

        $category = MenuCategory::query()->where('name', 'Small Chops')->firstOrFail();

        $this->assertSame('small-chops', $category->slug);

        $this->actingAs($this->owner)
            ->put(route('admin.menu-categories.update', [$this->hotel->slug, $category->id]), [
                'name' => 'Appetisers',
                'sort_order' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_categories', [
            'id' => $category->id,
            'name' => 'Appetisers',
            'slug' => 'appetisers',
            'sort_order' => 1,
        ]);

        $this->actingAs($this->owner)
            ->delete(route('admin.menu-categories.destroy', [$this->hotel->slug, $category->id]))
            ->assertRedirect(route('admin.menu-categories.index', $this->hotel->slug));
    }

    public function test_a_menu_category_with_items_cannot_be_deleted(): void
    {
        hotelContext()->set($this->hotel);
        $category = MenuCategory::factory()->create();
        MenuItem::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->owner)
            ->delete(route('admin.menu-categories.destroy', [$this->hotel->slug, $category->id]))
            ->assertStatus(422);

        $this->assertDatabaseHas('menu_categories', ['id' => $category->id]);
    }

    public function test_owner_can_manage_menu_items_with_comma_separated_tags(): void
    {
        hotelContext()->set($this->hotel);
        $category = MenuCategory::factory()->create(['name' => 'Mains']);

        $this->actingAs($this->owner)
            ->post(route('admin.menu-items.store', $this->hotel->slug), [
                'category_id' => $category->id,
                'name' => 'Jollof Rice',
                'description' => 'Smoky party jollof.',
                'price' => 3500,
                'dietary_tags' => 'vegetarian, spicy',
                'preparation_time' => 20,
                'is_available' => true,
                'is_featured' => true,
            ])
            ->assertSessionHasNoErrors();

        $item = MenuItem::query()->where('name', 'Jollof Rice')->firstOrFail();

        $this->assertSame(['vegetarian', 'spicy'], $item->dietary_tags);

        $this->actingAs($this->owner)
            ->put(route('admin.menu-items.update', [$this->hotel->slug, $item->id]), [
                'category_id' => $category->id,
                'name' => 'Chicken Jollof',
                'price' => 4500,
                'is_available' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', [
            'id' => $item->id,
            'name' => 'Chicken Jollof',
            'price' => 4500,
            'is_available' => false,
        ]);
    }

    public function test_receptionists_cannot_view_or_change_configuration_resources(): void
    {
        $receptionist = User::factory()->create();
        $receptionist->teams()->attach($this->hotel, ['role' => TeamRole::Receptionist->value]);

        // Room/menu configuration belongs to settings managers only.
        $this->actingAs($receptionist)
            ->get(route('admin.room-types.index', $this->hotel->slug))
            ->assertForbidden();

        $this->actingAs($receptionist)
            ->get(route('admin.room-types.create', $this->hotel->slug))
            ->assertForbidden();
    }

    public function test_resources_from_another_hotel_are_not_accessible(): void
    {
        $otherHotel = Team::factory()->create();
        $this->owner->teams()->attach($otherHotel, ['role' => TeamRole::Owner->value]);

        hotelContext()->set($otherHotel);
        $foreignType = RoomType::factory()->create(['name' => 'Foreign Suite']);

        $this->actingAs($this->owner)
            ->get(route('admin.room-types.edit', [$this->hotel->slug, $foreignType->id]))
            ->assertNotFound();
    }
}
