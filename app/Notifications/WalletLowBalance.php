<?php

namespace App\Notifications;

use App\Models\WalletTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WalletLowBalance extends Notification implements ShouldQueue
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
            ->subject('Low wallet balance — '.($hotel?->name ?? config('app.name')))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Your wallet balance is now '.number_format((float) $this->transaction->balance_after, 2).' '.($wallet?->currency ?? '').'.')
            ->line('Top up your wallet to keep paying for bookings and orders without interruption.')
            ->action('View wallet', url('/h/'.($hotel?->slug ?? '').'/wallet'))
            ->line('Thank you for choosing '.($hotel?->name ?? config('app.name')).'.');
    }
}
