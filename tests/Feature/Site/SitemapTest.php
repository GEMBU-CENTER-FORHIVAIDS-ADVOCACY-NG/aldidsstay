<?php

namespace Tests\Feature\Site;

use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_public_hotels(): void
    {
        $hotel = Team::factory()->create(['slug' => 'sitemap-hotel', 'is_public' => true]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml');
        $response->assertSee('/h/sitemap-hotel');
        $response->assertSee('/h/sitemap-hotel/rooms');
        $response->assertDontSee('/h/hidden-hotel');
    }
}
