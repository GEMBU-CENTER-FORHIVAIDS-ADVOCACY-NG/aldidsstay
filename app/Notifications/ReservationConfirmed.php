<?php

namespace App\Notifications;

use App\Models\TableReservation;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationConfirmed extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    private readonly ?string $hotelEmail;

    private readonly string $hotelName;

    private readonly string $hotelSlug;

    private readonly string $when;

    private readonly int $partySize;

    private readonly ?string $tableName;

    private readonly string $name;

    public function __construct(TableReservation $reservation)
    {
        $reservation->loadMissing(['hotel', 'table']);

        $hotel = $reservation->hotel;

        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->hotelEmail = $hotel?->email;
        $this->when = ($reservation->reservation_date?->toFormattedDateString() ?? '-').' at '.
            substr((string) $reservation->reservation_time, 0, 5);
        $this->partySize = (int) $reservation->party_size;
        $this->tableName = $reservation->table?->name;
        $this->name = $reservation->contact_name;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Table reserved — {$this->hotelName}")
            ->greeting('Hello '.($notifiable->name ?? $this->name).',')
            ->line('Your table is reserved for '.$this->when.' (party of '.$this->partySize.').');

        if ($this->tableName !== null) {
            $message->line('Table: '.$this->tableName);
        }

        return $this->applyHotelBranding(
            $message
                ->action('View reservation', url('/h/'.$this->hotelSlug.'/my-reservations'))
                ->line('Please arrive on time; we hold tables for 15 minutes.')
                ->line('Thank you for choosing '.$this->hotelName.'.'),
            $this->hotelEmail,
            $this->hotelName,
        );
    }
}
