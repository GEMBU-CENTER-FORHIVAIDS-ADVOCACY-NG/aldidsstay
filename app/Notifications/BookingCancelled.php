<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingCancelled extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    public function __construct(
        public readonly Booking $booking,
        public readonly ?string $reason = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hotel = $this->booking->hotel;
        $hotelName = $hotel?->name ?? config('app.name');

        $message = (new MailMessage)
            ->subject("Booking cancelled — {$this->booking->reference}")
            ->line("Your booking {$this->booking->reference} at {$hotelName} has been cancelled.");

        if ($this->reason) {
            $message->line('Reason: '.$this->reason);
        }

        return $this->applyHotelBranding(
            $message->line('If you did not request this cancellation, please contact us.'),
            $hotel?->email,
            $hotelName,
        );
    }
}
