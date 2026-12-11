<?php

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Enums\HotelStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\BookingReminder;
use App\Services\Messaging\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class SendBookingReminders implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $hours = (int) config('hotel.booking.reminder_hours_before', 24);
        $target = now()->addHours($hours);

        foreach (Team::query()->where('status', HotelStatus::Active->value)->get() as $hotel) {
            hotelContext()->set($hotel);

            Booking::query()
                ->where('status', BookingStatus::Confirmed)
                ->whereNull('reminder_sent_at')
                ->whereBetween('check_in', [
                    $target->copy()->startOfDay(),
                    $target->copy()->endOfDay(),
                ])
                ->with(['user', 'guest', 'room.roomType'])
                ->each(function (Booking $booking): void {
                    $email = $booking->user?->email ?? $booking->guest?->email;

                    if ($booking->user) {
                        $booking->user->notify(new BookingReminder($booking));
                    } elseif ($email) {
                        Notification::route('mail', $email)->notify(new BookingReminder($booking));
                    } else {
                        return;
                    }

                    app(SmsService::class)->sendSms(
                        $booking->guest?->phone ?? $booking->user?->phone,
                        "Reminder: your stay ({$booking->reference}) starts tomorrow. We look forward to welcoming you.",
                    );

                    $booking->forceFill(['reminder_sent_at' => now()])->save();
                });
        }

        hotelContext()->clear();
    }
}
