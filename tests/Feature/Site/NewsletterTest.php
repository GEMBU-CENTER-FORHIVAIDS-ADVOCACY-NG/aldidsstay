<?php

namespace Tests\Feature\Site;

use App\Models\NewsletterSubscriber;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_subscribe_to_hotel_newsletter(): void
    {
        $hotel = Team::factory()->create(['slug' => 'news-hotel']);

        $this->post(route('public.newsletter.store', $hotel->slug), [
            'email' => 'Guest@example.com',
            'name' => 'Guest',
        ])->assertRedirect();

        $this->assertDatabaseHas('newsletter_subscribers', [
            'team_id' => $hotel->id,
            'email' => 'guest@example.com',
        ]);
    }

    public function test_newsletter_subscription_is_idempotent(): void
    {
        $hotel = Team::factory()->create(['slug' => 'news-idem']);
        NewsletterSubscriber::create([
            'team_id' => $hotel->id, 'email' => 'guest@example.com', 'subscribed_at' => now()->subDay(),
        ]);

        $this->post(route('public.newsletter.store', $hotel->slug), ['email' => 'guest@example.com'])
            ->assertRedirect();

        $this->assertSame(1, NewsletterSubscriber::query()->where('team_id', $hotel->id)->count());
    }
}
