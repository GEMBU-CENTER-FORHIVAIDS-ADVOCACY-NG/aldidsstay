<?php

namespace App\Notifications;

use App\Models\Wallet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WalletFrozen extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Wallet $wallet,
        public readonly string $reason,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hotel = $this->wallet->hotel;

        return (new MailMessage)
            ->subject('Wallet frozen — '.($hotel?->name ?? config('app.name')))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Spending from your wallet at '.($hotel?->name ?? 'this hotel').' has been paused.')
            ->line('Reason: '.$this->reason)
            ->line('Please contact the hotel if you believe this is a mistake.');
    }
}
