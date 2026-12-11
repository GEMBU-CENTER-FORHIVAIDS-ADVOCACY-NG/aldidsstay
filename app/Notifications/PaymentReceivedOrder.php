<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceivedOrder extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    public function __construct(
        public readonly Payment $payment,
        public readonly Order $order,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hotel = $this->order->hotel;
        $hotelName = $hotel?->name ?? config('app.name');
        $amount = number_format((float) $this->payment->amount, 2).' '.$this->payment->currency;

        $message = (new MailMessage)
            ->subject('Payment received — '.$this->order->order_number)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('We have received your payment of '.$amount.' for order '.$this->order->order_number.'.')
            ->line('Payment reference: '.$this->payment->reference)
            ->line('Gateway reference: '.($this->payment->maskedGatewayReference() ?? '—'))
            ->action('Track your order', url('/h/'.$hotel?->slug.'/my-orders/'.$this->order->order_number))
            ->line('Thank you for choosing '.$hotelName.'.');

        return $this->applyHotelBranding($message, $hotel?->email, $hotelName);
    }
}
