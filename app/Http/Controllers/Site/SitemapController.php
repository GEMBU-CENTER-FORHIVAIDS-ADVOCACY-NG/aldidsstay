<?php

namespace App\Http\Controllers\Site;

use App\Enums\HotelStatus;
use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $hotels = Team::query()
            ->where('is_public', true)
            ->where('status', HotelStatus::Active->value)
            ->orderBy('name')
            ->get(['slug', 'updated_at']);

        $urls = [];
        foreach ($hotels as $hotel) {
            $base = url('/h/'.$hotel->slug);
            foreach (['', '/rooms', '/restaurant', '/menu', '/gallery', '/about', '/contact', '/review', '/faq', '/terms', '/privacy'] as $path) {
                $urls[] = [
                    'loc' => $base.$path,
                    'lastmod' => $hotel->updated_at?->toAtomString(),
                ];
            }
        }

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml');
    }
}
