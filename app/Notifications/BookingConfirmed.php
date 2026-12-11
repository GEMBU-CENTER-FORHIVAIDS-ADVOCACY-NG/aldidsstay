<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingConfirmed extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    private readonly ?string $hotelEmail;

    private readonly string $reference;

    private readonly ?string $guestName;

    private readonly string $hotelName;

    private readonly string $hotelSlug;

    private readonly string $roomName;

    private readonly string $checkIn;

    private readonly string $checkOut;

    private readonly string $total;

    private readonly string $currency;

    private readonly string $status;

    public function __construct(Booking $booking)
    {
        $booking->loadMissing(['room.roomType', 'hotel', 'guest', 'user']);

        $hotel = $booking->hotel;
        $room = $booking->room;

        $this->reference = $booking->reference;
        $this->guestName = $booking->guest?->full_name ?? $booking->user?->name;
        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->hotelEmail = $hotel?->email;
        $this->roomName = $room
            ? $room->number.' ('.($room->roomType?->name ?? 'Room').')'
            : 'Room details unavailable';
        $this->checkIn = $booking->check_in?->toFormattedDateString() ?? '-';
        $this->checkOut = $booking->check_out?->toFormattedDateString() ?? '-';
        $this->total = number_format((float) $booking->total, 2);
        $this->currency = $hotel?->currency ?? '';
        $this->status = $booking->status?->label() ?? (string) $booking->status;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Your booking at {$this->hotelName} — {$this->reference}")
            ->greeting('Hello '.($this->guestName ?? $notifiable->name ?? 'there').',')
            ->line('Your booking request has been received.')
            ->line('Reference: '.$this->reference)
            ->line('Room: '.$this->roomName)
            ->line('Check-in: '.$this->checkIn)
            ->line('Check-out: '.$this->checkOut)
            ->line('Total: '.$this->total.' '.$this->currency)
            ->line('Status: '.$this->status)
            ->action('View booking', url('/h/'.$this->hotelSlug.'/my-bookings/'.$this->reference))
            ->line('Thank you for choosing '.$this->hotelName.'.');

        return $this->applyHotelBranding($message, $this->hotelEmail, $this->hotelName);
    }
}
