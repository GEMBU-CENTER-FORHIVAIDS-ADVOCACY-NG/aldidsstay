<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates admin API calls with the hotel's API key (Settings → API).
 * The plain key is shown once at generation time; only its SHA-256 hash
 * is stored.
 */
class EnsureHotelApiKey
{
    public const SETTING_KEY = 'api.key_hash';

    public function handle(Request $request, Closure $next): Response
    {
        $hotel = currentHotel();

        if ($hotel === null) {
            abort(404, 'Hotel not found.');
        }

        $provided = (string) $request->header('X-Api-Key', '');

        if ($provided === '') {
            abort(401, 'A hotel API key is required (X-Api-Key header).');
        }

        $stored = Setting::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('key', self::SETTING_KEY)
            ->value('value');

        if (! is_string($stored) || $stored === '' || ! hash_equals($stored, hash('sha256', $provided))) {
            abort(401, 'Invalid hotel API key.');
        }

        return $next($request);
    }
}
