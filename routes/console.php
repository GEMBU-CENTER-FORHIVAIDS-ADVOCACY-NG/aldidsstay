<?php

use App\Jobs\ExpirePendingBookings;
use App\Jobs\SendBookingReminders;
use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

Schedule::job(new ExpirePendingBookings)
    ->hourly()
    ->description('Expire unpaid pending bookings');

Schedule::job(new SendBookingReminders)
    ->hourly()
    ->description('Send upcoming check-in reminders');
