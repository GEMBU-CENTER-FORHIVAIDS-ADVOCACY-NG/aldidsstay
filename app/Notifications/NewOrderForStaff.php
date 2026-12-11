<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Concerns\HotelBrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrderForStaff extends Notification implements ShouldQueue
{
    use HotelBrandedMail, Queueable;

    private readonly string $orderNumber;

    private readonly string $hotelName;

    private readonly ?string $hotelEmail;

    private readonly string $hotelSlug;

    private readonly string $summary;

    private readonly string $total;

    private readonly ?string $orderUrl;

    public function __construct(Order $order)
    {
        $order->loadMissing(['items.menuItem', 'hotel', 'guest', 'user', 'table']);

        $hotel = $order->hotel;

        $this->orderNumber = $order->order_number;
        $this->hotelName = $hotel?->name ?? config('app.name');
        $this->hotelEmail = $hotel?->email;
        $this->hotelSlug = $hotel?->slug ?? '';
        $this->total = number_format((float) $order->total, 2).' '.($hotel?->currency ?? '');
        $this->orderUrl = $hotel !== null ? url('/'.$hotel->slug.'/orders/'.$order->id) : null;

        $guestName = $order->guest?->full_name ?? $order->user?->name ?? 'Guest';
        $items = $order->items
            ->map(fn ($item) => $item->quantity.' × '.($item->menuItem?->name ?? 'Menu item'))
            ->implode(', ');

        $this->summary = $order->type->label().' · '.($order->table?->name ?? 'No table').' · '.$guestName.($items !== '' ? ' · '.$items : '');
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('New order '.$this->orderNumber.' — '.$this->hotelName)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('A new order was placed at '.$this->hotelName.'.')
            ->line($this->summary)
            ->line('Total: '.$this->total);

        if ($this->orderUrl !== null) {
            $message->action('Open order', $this->orderUrl);
        }

        return $this->applyHotelBranding($message, $this->hotelEmail, $this->hotelName);
    }
}
