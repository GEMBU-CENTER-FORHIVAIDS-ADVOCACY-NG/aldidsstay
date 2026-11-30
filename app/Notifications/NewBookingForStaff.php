<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewBookingForStaff extends Notification implements ShouldQueue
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

        return (new MailMessage)
            ->subject('New booking '.$booking->reference)
            ->line('A new booking was made at '.($hotel?->name ?? config('app.name')).'.')
            ->line('Guest: '.($booking->guest?->full_name ?? 'Unknown'))
            ->line('Room: '.$booking->room->number.' ('.$booking->room->roomType->name.')')
            ->line('Dates: '.$booking->check_in->toFormattedDateString().' to '.$booking->check_out->toFormattedDateString())
            ->line('Total: '.number_format((float) $booking->total, 2).' '.$hotel?->currency)
            ->action('Open dashboard', url('/'.$hotel?->slug.'/dashboard'));
    }
}
