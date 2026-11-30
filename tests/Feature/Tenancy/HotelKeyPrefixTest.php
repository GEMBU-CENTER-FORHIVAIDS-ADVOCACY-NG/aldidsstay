<?php

namespace Tests\Feature\Tenancy;

use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class HotelKeyPrefixTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        hotelContext()->clear();

        parent::tearDown();
    }

    public function test_cache_keys_are_namespaced_per_hotel(): void
    {
        $hotelA = Team::factory()->create();
        $hotelB = Team::factory()->create();

        hotelContext()->set($hotelA);
        $keyA = hotelCacheKey('menu');
        $tagsA = hotelCacheTags();
        Cache::put($keyA, 'hotel-a-menu');

        hotelContext()->set($hotelB);
        $keyB = hotelCacheKey('menu');
        $tagsB = hotelCacheTags();
        Cache::put($keyB, 'hotel-b-menu');

        $this->assertSame('hotel:'.$hotelA->id.':menu', $keyA);
        $this->assertSame('hotel:'.$hotelB->id.':menu', $keyB);
        $this->assertNotSame($keyA, $keyB);
        $this->assertSame(['hotel:'.$hotelA->id], $tagsA);
        $this->assertSame(['hotel:'.$hotelB->id], $tagsB);
        $this->assertSame('hotel-a-menu', Cache::get($keyA));
        $this->assertSame('hotel-b-menu', Cache::get($keyB));
    }

    public function test_storage_paths_are_namespaced_per_hotel(): void
    {
        $hotel = Team::factory()->create();

        $this->assertSame(
            'hotels/'.$hotel->id.'/logos/logo.png',
            hotelStoragePath('logos/logo.png', $hotel->id),
        );
        $this->assertStringContainsString(
            '/storage/hotels/'.$hotel->id.'/logos/logo.png',
            hotelStorageUrl('logos/logo.png', $hotel->id),
        );
        $this->assertStringContainsString(
            '/storage/hotels/99/covers/cover.png',
            hotelStorageUrl('hotels/99/covers/cover.png'),
        );
    }

    public function test_prefix_helpers_require_an_active_hotel(): void
    {
        hotelContext()->clear();

        $this->expectException(RuntimeException::class);

        hotelCacheKey('menu');
    }
}
