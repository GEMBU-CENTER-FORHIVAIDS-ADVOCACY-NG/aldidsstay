<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LowStockAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $itemName,
        public readonly string $balance,
        public readonly int $hotelId,
        public readonly string $hotelName,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Low stock — '.$this->itemName.' · '.$this->hotelName)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line($this->itemName.' is low on stock (remaining: '.$this->balance.').')
            ->line('Please restock it from the inventory page in the admin dashboard.');
    }
}
