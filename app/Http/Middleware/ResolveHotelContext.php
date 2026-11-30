<?php

namespace App\Http\Middleware;

use App\Enums\HotelStatus;
use App\Models\Team;
use App\Support\HotelContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active hotel for the request:
 *  - public hotel pages use the {hotel} route parameter (slug)
 *  - staff pages use the authenticated user's current hotel
 *  - an explicit {team} parameter may override it for members only
 */
class ResolveHotelContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(HotelContext::class);
        $hotel = null;

        $slug = $request->route('hotel');

        if (is_string($slug) || is_int($slug)) {
            $hotel = is_int($slug)
                ? Team::query()->find($slug)
                : Team::query()->where('slug', $slug)->first();

            abort_if(
                $hotel === null || $hotel->status !== HotelStatus::Active,
                404,
                'Hotel not found.',
            );
        }

        if ($hotel === null && auth()->check()) {
            $hotel = auth()->user()->currentTeam;
        }

        $routeTeam = $request->route('team');

        if ($routeTeam instanceof Team && auth()->user()?->belongsToTeam($routeTeam)) {
            $hotel = $routeTeam;
        }

        $context->set($hotel);

        return $next($request);
    }
}
