<?php

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Enums\HotelStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Notifications\BookingCancelled;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Releases rooms held by unpaid pending bookings after the configured window.
 * Runs platform-wide: each hotel is set as the active context before writes.
 */
class ExpirePendingBookings implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $cutoff = now()->subHours((int) config('hotel.booking.pending_expiry_hours', 24));

        foreach (Team::query()->where('status', HotelStatus::Active->value)->get() as $hotel) {
            hotelContext()->set($hotel);

            Booking::query()
                ->where('status', BookingStatus::Pending)
                ->where('created_at', '<', $cutoff)
                ->each(function (Booking $booking): void {
                    $booking->update([
                        'status' => BookingStatus::Cancelled,
                        'cancelled_at' => now(),
                    ]);

                    $email = $booking->guest?->email ?? $booking->user?->email;

                    if ($booking->user) {
                        $booking->user->notify(new BookingCancelled(
                            $booking,
                            'The reservation was not confirmed in time.',
                        ));
                    } elseif ($email) {
                        Notification::route('mail', $email)->notify(new BookingCancelled(
                            $booking,
                            'The reservation was not confirmed in time.',
                        ));
                    }
                });
        }

        hotelContext()->clear();
    }
}
