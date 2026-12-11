<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    public function __construct(
        public readonly Payment $payment,
        public readonly Booking $booking,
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
        $amount = number_format((float) $this->payment->amount, 2).' '.$this->payment->currency;

        $message = (new MailMessage)
            ->subject('Payment received — '.$this->booking->reference)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('We have received your payment of '.$amount.'.')
            ->line('Booking reference: '.$this->booking->reference)
            ->line('Payment reference: '.$this->payment->reference)
            ->line('Gateway reference: '.($this->payment->maskedGatewayReference() ?? '—'))
            ->line('Booking status: '.$this->booking->status->label())
            ->action('View booking', url('/h/'.$hotel?->slug.'/my-bookings/'.$this->booking->reference))
            ->line('Thank you for choosing '.$hotelName.'.');

        return $this->applyHotelBranding($message, $hotel?->email, $hotelName);
    }
}
