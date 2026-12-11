<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class BookingPaymentLink extends Notification implements ShouldQueue
{
    use Queueable;

    private readonly string $hotelName;

    private readonly string $hotelSlug;

    private readonly string $reference;

    private readonly string $amount;

    private readonly string $url;

    public function __construct(Booking $booking)
    {
        $booking->loadMissing(['hotel', 'guest', 'user']);

        $hotel = $booking->hotel;

        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->reference = $booking->reference;
        $this->amount = number_format($booking->outstandingAmount(), 2).' '.($hotel?->currency ?? '');
        $this->url = URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDays(7),
            ['hotel' => $this->hotelSlug, 'booking' => $booking->reference],
        );
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Payment link — {$this->reference} · {$this->hotelName}")
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('You can pay your outstanding balance of '.$this->amount.' for booking '.$this->reference.' securely at the link below.')
            ->action('Pay now', $this->url)
            ->line('Thank you for choosing '.$this->hotelName.'.');
    }
}
