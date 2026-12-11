<?php

namespace App\Notifications;

use App\Models\Guest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuestAccountInvite extends Notification implements ShouldQueue
{
    use Queueable;

    private readonly string $hotelName;

    private readonly string $guestName;

    public function __construct(Guest $guest)
    {
        $guest->loadMissing('hotel');

        $this->hotelName = $guest->hotel?->name ?? config('app.name');
        $this->guestName = $guest->full_name;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Create your account — '.$this->hotelName)
            ->greeting('Hello '.$this->guestName.',')
            ->line('Create an account to manage your bookings, orders and hotel wallet in one place.')
            ->line('Use the same email address you booked with and your existing guest profile and wallet will be linked automatically.')
            ->action('Create account', url('/register'))
            ->line('Thank you for choosing '.$this->hotelName.'.');
    }
}
