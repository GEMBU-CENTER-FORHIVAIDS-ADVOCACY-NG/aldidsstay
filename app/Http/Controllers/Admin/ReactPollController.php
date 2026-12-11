<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * React-poll driver for local development: an open staff tab polls every
 * 30s and this endpoint (instead of Lerd/Systemd workers) runs due
 * scheduled tasks, pulls online bookings/orders for the current hotel,
 * and drains the jobs queue briefly. Cache locks keep concurrent tabs
 * from duplicating work. Production should still run real workers via
 * Supervisor + cron; this endpoint is harmless there but redundant.
 */
class ReactPollController extends Controller
{
    public function __invoke(string $current_team): JsonResponse
    {
        $hotel = Team::query()->where('slug', $current_team)->firstOrFail();

        $before = $this->fingerprint();

        $ran = [
            'schedule' => $this->oncePerWindow(
                'react-poll:schedule:'.now()->format('Y-m-d-H:i'),
                70,
                fn () => Artisan::call('schedule:run'),
            ),
            'sync' => filled(config('services.aldidsstay_sync.base_url'))
                && filled(config('services.aldidsstay_sync.api_key'))
                && $this->oncePerWindow(
                    "react-poll:sync:{$hotel->slug}:".intdiv(now()->timestamp, 30),
                    35,
                    function () use ($hotel): void {
                        // Push locally-created bookings up first (so online
                        // room status is correct), then pull online changes.
                        Artisan::call("sync:push --hotel={$hotel->slug}");
                        Artisan::call("sync:online --hotel={$hotel->slug}");
                    },
                ),
            'queue' => config('queue.default') !== 'sync'
                && $this->oncePerWindow(
                    'react-poll:queue',
                    20,
                    fn () => Artisan::call('queue:work --stop-when-empty --max-time=10 --tries=3 --timeout=90'),
                ),
        ];

        return response()->json([
            'changed' => $this->fingerprint() !== $before,
            'ran' => $ran,
        ]);
    }

    /**
     * Run $work only for the first caller inside the lock window.
     * Failures are logged and swallowed — a poll must never break the page.
     */
    private function oncePerWindow(string $key, int $ttl, callable $work): bool
    {
        if (! Cache::add($key, true, $ttl)) {
            return false;
        }

        try {
            $work();
        } catch (Throwable $exception) {
            Log::warning('React poll task failed.', ['key' => $key, 'exception' => $exception]);
        }

        return true;
    }

    /**
     * Cheap change detector over the tables a poll can affect, so the
     * frontend only reloads the page when something actually changed.
     *
     * @return array<string, array{count: int, latest: string|null}>
     */
    private function fingerprint(): array
    {
        $result = [];

        foreach (['bookings', 'orders', 'payments', 'housekeeping_tasks'] as $table) {
            try {
                $result[$table] = [
                    'count' => DB::table($table)->count(),
                    'latest' => DB::table($table)->max('updated_at'),
                ];
            } catch (Throwable) {
                $result[$table] = ['count' => 0, 'latest' => null];
            }
        }

        return $result;
    }
}
