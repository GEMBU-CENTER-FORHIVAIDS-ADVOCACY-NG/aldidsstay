<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderConfirmed extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    private readonly ?string $hotelEmail;

    private readonly string $orderNumber;

    private readonly string $hotelName;

    private readonly string $hotelSlug;

    private readonly string $total;

    private readonly string $currency;

    /** @var array<int, string> */
    private readonly array $lines;

    private readonly string $notes;

    public function __construct(Order $order, ?string $paymentNote = null)
    {
        $order->loadMissing(['items.menuItem', 'hotel', 'guest', 'user']);

        $hotel = $order->hotel;

        $this->orderNumber = $order->order_number;
        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->hotelEmail = $hotel?->email;
        $this->total = number_format((float) $order->total, 2);
        $this->currency = $hotel?->currency ?? '';
        $this->lines = $order->items
            ->map(fn ($item) => $item->quantity.' × '.($item->menuItem?->name ?? 'Menu item').' — '.number_format((float) $item->quantity * (float) $item->unit_price, 2).' '.($hotel?->currency ?? ''))
            ->values()
            ->all();
        $outstanding = $order->outstandingAmount();
        $this->notes = $paymentNote ?? ($outstanding > 0.01
            ? 'Balance due: '.number_format($outstanding, 2).' '.$this->currency.'. You can pay at the hotel or online from your order page.'
            : 'This order is fully paid. Thank you.');
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Your order at {$this->hotelName} — {$this->orderNumber}")
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Your order has been received and sent to the kitchen.');

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $this->applyHotelBranding(
            $message
                ->line('Total: '.$this->total.' '.$this->currency)
                ->line($this->notes)
                ->action('Track your order', url('/h/'.$this->hotelSlug.'/my-orders/'.$this->orderNumber))
                ->line('Thank you for choosing '.$this->hotelName.'.'),
            $this->hotelEmail,
            $this->hotelName,
        );
    }
}
