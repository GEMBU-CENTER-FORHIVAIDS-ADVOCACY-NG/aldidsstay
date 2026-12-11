<?php

namespace App\Jobs;

use App\Enums\HotelStatus;
use App\Models\Team;
use App\Services\Housekeeping\HousekeepingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily housekeeping round: every occupied or available room gets a
 * cleaning task (auto-assigned to housekeepers). Rooms that already have
 * an open task are skipped by HousekeepingService.
 */
class CreateDailyCleaningTasks implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $service = app(HousekeepingService::class);

        foreach (Team::query()->where('status', HotelStatus::Active->value)->get() as $hotel) {
            hotelContext()->set($hotel);
            $service->createDailyTasksForHotel($hotel);
        }

        hotelContext()->clear();
    }
}
