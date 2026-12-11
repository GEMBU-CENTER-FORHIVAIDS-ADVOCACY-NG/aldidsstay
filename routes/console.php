<?php

use App\Jobs\CreateDailyCleaningTasks;
use App\Jobs\ExpirePendingBookings;
use App\Jobs\SendBookingReminders;
use App\Jobs\VerifyStalePayments;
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

Schedule::job(new VerifyStalePayments)
    ->everyFifteenMinutes()
    ->description('Re-verify stale pending payments');

Schedule::job(new CreateDailyCleaningTasks)
    ->dailyAt('08:00')
    ->description('Create daily cleaning tasks for occupied and available rooms');

Schedule::command('wallets:reconcile')
    ->daily()
    ->description('Report wallet ledger mismatches');
