<?php

namespace App\Notifications;

use App\Models\WalletTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WalletAdjusted extends Notification implements ShouldQueue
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
        $direction = $this->transaction->type?->value === 'credit' ? 'credited' : 'debited';

        return (new MailMessage)
            ->subject('Wallet adjustment — '.($hotel?->name ?? config('app.name')))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Your wallet was '.$direction.' by '.number_format((float) $this->transaction->amount, 2).' '.$wallet?->currency.'.')
            ->line('Reason: '.($this->transaction->description ?? 'Staff adjustment'))
            ->line('New balance: '.number_format((float) $this->transaction->balance_after, 2).' '.$wallet?->currency.'.');
    }
}
