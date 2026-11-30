<?php

namespace App\Notifications;

use App\Models\WalletTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WalletDebited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WalletTransaction $transaction) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $wallet = $this->transaction->wallet;
        $hotel = $wallet?->hotel;

        return (new MailMessage)
            ->subject('Wallet payment — '.($hotel?->name ?? config('app.name')))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line(number_format((float) $this->transaction->amount, 2).' '.$wallet?->currency.' was paid from your wallet.')
            ->line('Remaining balance: '.number_format((float) $this->transaction->balance_after, 2).' '.$wallet?->currency.'.')
            ->line('Reference: '.$this->transaction->reference)
            ->line($this->transaction->description ?? 'Thank you for choosing '.($hotel?->name ?? config('app.name')).'.');
    }
}
