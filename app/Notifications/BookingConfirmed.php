<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Booking $booking) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $hotel = $booking->hotel;
        $hotelName = $hotel?->name ?? config('app.name');

        return (new MailMessage)
            ->subject("Your booking at {$hotelName} — {$booking->reference}")
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Your booking request has been received.')
            ->line('Reference: '.$booking->reference)
            ->line('Room: '.$booking->room->number.' ('.$booking->room->roomType->name.')')
            ->line('Check-in: '.$booking->check_in->toFormattedDateString())
            ->line('Check-out: '.$booking->check_out->toFormattedDateString())
            ->line('Total: '.number_format((float) $booking->total, 2).' '.$hotel?->currency)
            ->line('Status: '.$booking->status->label())
            ->action('View booking', url('/h/'.$hotel?->slug.'/my-bookings/'.$booking->reference))
            ->line('Thank you for choosing '.$hotelName.'.');
    }
}
