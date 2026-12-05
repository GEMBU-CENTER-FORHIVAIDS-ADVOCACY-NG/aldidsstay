<?php

namespace Tests\Feature\Admin;

use App\Enums\TeamRole;
use App\Models\Offer;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfferTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_promo_code(): void
    {
        $hotel = Team::factory()->create(['slug' => 'offer-hotel']);
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        hotelContext()->set($hotel);

        $this->actingAs($manager)
            ->post(route('admin.offers.store', $hotel->slug), [
                'title' => 'Weekend Deal',
                'slug' => 'weekend-deal',
                'code' => 'save10',
                'discount_type' => 'percent',
                'discount_percent' => 10,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.offers.index', $hotel->slug));

        $this->assertDatabaseHas('offers', [
            'team_id' => $hotel->id,
            'code' => 'SAVE10',
            'discount_type' => 'percent',
        ]);
    }

    public function test_offers_index_renders(): void
    {
        $hotel = Team::factory()->create(['slug' => 'offer-list']);
        $manager = User::factory()->create();
        $manager->teams()->attach($hotel, ['role' => TeamRole::Manager->value]);
        Offer::create([
            'team_id' => $hotel->id, 'title' => 'Deal', 'slug' => 'deal', 'code' => 'DEAL',
            'discount_type' => 'percent', 'discount_percent' => 5, 'is_active' => true,
        ]);
        hotelContext()->set($hotel);

        $this->actingAs($manager)
            ->get(route('admin.offers.index', $hotel->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/offers/index')
                ->has('offers', 1));
    }

    public function test_waiter_cannot_manage_offers(): void
    {
        $hotel = Team::factory()->create(['slug' => 'offer-auth']);
        $waiter = User::factory()->create();
        $waiter->teams()->attach($hotel, ['role' => TeamRole::Waiter->value]);
        hotelContext()->set($hotel);

        $this->actingAs($waiter)
            ->get(route('admin.offers.index', $hotel->slug))
            ->assertForbidden();
    }
}
