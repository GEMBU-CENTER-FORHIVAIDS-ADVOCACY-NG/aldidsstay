<?php

namespace Tests\Feature;

use App\Enums\HotelStatus;
use App\Models\ContactMessage;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    private function hotel(array $attributes = []): Team
    {
        return Team::factory()->create(array_merge([
            'is_public' => true,
            'status' => HotelStatus::Active,
        ], $attributes));
    }

    public function test_home_page_is_scoped_to_the_resolved_hotel(): void
    {
        $hotelA = $this->hotel(['name' => 'Alpha Inn', 'slug' => 'alpha-inn']);
        $hotelB = $this->hotel(['name' => 'Beta Inn', 'slug' => 'beta-inn']);

        hotelContext()->set($hotelA);
        $roomA = RoomType::factory()->create(['name' => 'Alpha Suite', 'is_active' => true]);

        hotelContext()->set($hotelB);
        $roomB = RoomType::factory()->create(['name' => 'Beta Suite', 'is_active' => true]);

        hotelContext()->clear();

        $this->get('/h/alpha-inn')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/home')
                ->where('hotel.slug', 'alpha-inn')
                ->where('featuredRooms.0.name', 'Alpha Suite')
                ->missing('featuredRooms.1'));

        $this->get('/h/beta-inn')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/home')
                ->where('hotel.slug', 'beta-inn')
                ->where('featuredRooms.0.name', 'Beta Suite'));

        $this->assertNotSame($roomA->team_id, $roomB->team_id);
    }

    public function test_unknown_hotel_returns_404(): void
    {
        $this->get('/h/does-not-exist')->assertNotFound();
    }

    public function test_suspended_and_private_hotels_are_not_public(): void
    {
        $suspended = $this->hotel([
            'slug' => 'suspended-hotel',
            'status' => HotelStatus::Suspended,
        ]);
        $private = $this->hotel([
            'slug' => 'private-hotel',
            'is_public' => false,
        ]);

        $this->get('/h/'.$suspended->slug)->assertNotFound();
        $this->get('/h/'.$private->slug)->assertNotFound();
    }

    public function test_room_detail_cannot_load_another_hotels_room_type(): void
    {
        $hotelA = $this->hotel(['slug' => 'alpha-inn']);
        $hotelB = $this->hotel(['slug' => 'beta-inn']);

        hotelContext()->set($hotelB);
        $roomB = RoomType::factory()->create(['is_active' => true]);

        hotelContext()->clear();

        $this->get('/h/alpha-inn/rooms/'.$roomB->slug)->assertNotFound();
    }

    public function test_rooms_page_filters_by_capacity_and_price(): void
    {
        $hotel = $this->hotel(['slug' => 'filter-hotel']);

        hotelContext()->set($hotel);
        RoomType::factory()->create([
            'name' => 'Small room',
            'capacity' => 1,
            'base_price' => 10000,
            'is_active' => true,
        ]);
        RoomType::factory()->create([
            'name' => 'Large room',
            'capacity' => 6,
            'base_price' => 90000,
            'is_active' => true,
        ]);
        hotelContext()->clear();

        $this->get('/h/filter-hotel/rooms?capacity=4')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/rooms')
                ->where('roomTypes.0.name', 'Large room')
                ->missing('roomTypes.1'));

        $this->get('/h/filter-hotel/rooms?max_price=20000')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('roomTypes.0.name', 'Small room')
                ->missing('roomTypes.1'));
    }

    public function test_contact_form_is_scoped_and_validated(): void
    {
        $hotel = $this->hotel(['slug' => 'contact-hotel']);

        $this->post('/h/contact-hotel/contact', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'message' => 'I would like to know about your family suites.',
        ])->assertRedirect();

        $message = ContactMessage::query()->firstOrFail();
        $this->assertSame($hotel->id, $message->team_id);
        $this->assertSame('ada@example.com', $message->email);

        $this->post('/h/contact-hotel/contact', [
            'name' => 'Ada',
            'email' => 'not-an-email',
            'message' => 'short',
        ])->assertSessionHasErrors(['email', 'message']);
    }
}
