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

    private readonly string $reference;

    private readonly string $hotelName;

    private readonly string $hotelSlug;

    private readonly string $guestName;

    private readonly string $roomName;

    private readonly string $checkIn;

    private readonly string $checkOut;

    private readonly string $total;

    private readonly string $currency;

    public function __construct(Booking $booking)
    {
        $booking->loadMissing(['room.roomType', 'hotel', 'guest', 'user']);

        $hotel = $booking->hotel;
        $room = $booking->room;

        $this->reference = $booking->reference;
        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->guestName = $booking->guest?->full_name ?? $booking->user?->name ?? 'Unknown';
        $this->roomName = $room
            ? $room->number.' ('.($room->roomType?->name ?? 'Room').')'
            : 'Room details unavailable';
        $this->checkIn = $booking->check_in?->toFormattedDateString() ?? '-';
        $this->checkOut = $booking->check_out?->toFormattedDateString() ?? '-';
        $this->total = number_format((float) $booking->total, 2);
        $this->currency = $hotel?->currency ?? '';
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New booking '.$this->reference)
            ->line('A new booking was made at '.$this->hotelName.'.')
            ->line('Guest: '.$this->guestName)
            ->line('Room: '.$this->roomName)
            ->line('Dates: '.$this->checkIn.' to '.$this->checkOut)
            ->line('Total: '.$this->total.' '.$this->currency)
            ->action('Open dashboard', url('/'.$this->hotelSlug.'/dashboard'));
    }
}
