<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentRefunded extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    public function __construct(
        public readonly Payment $payment,
        public readonly Booking $booking,
        public readonly float $amount,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hotel = $this->booking->hotel;

        $message = (new MailMessage)
            ->subject('Refund issued — '.$this->booking->reference)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('A refund of '.number_format($this->amount, 2).' '.$this->payment->currency.' has been issued.')
            ->line('Booking reference: '.$this->booking->reference)
            ->line('Payment reference: '.$this->payment->reference)
            ->line('Thank you for choosing '.($hotel?->name ?? config('app.name')).'.');

        return $this->applyHotelBranding($message, $hotel?->email, $hotel?->name);
    }
}
