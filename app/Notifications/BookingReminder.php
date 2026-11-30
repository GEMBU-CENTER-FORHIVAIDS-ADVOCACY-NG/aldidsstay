<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingReminder extends Notification implements ShouldQueue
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
        $hotel = $this->booking->hotel;
        $hotelName = $hotel?->name ?? config('app.name');

        return (new MailMessage)
            ->subject("Your stay at {$hotelName} is tomorrow")
            ->line('A friendly reminder that your check-in is tomorrow, '.$this->booking->check_in->toFormattedDateString().'.')
            ->line('Reference: '.$this->booking->reference)
            ->line('Room: '.$this->booking->room->roomType->name)
            ->line('Check-in time: '.($hotel?->check_in_time ?? '14:00'))
            ->line('Please bring a valid photo ID.')
            ->action('View booking', url('/h/'.$hotel?->slug.'/my-bookings/'.$this->booking->reference));
    }
}
