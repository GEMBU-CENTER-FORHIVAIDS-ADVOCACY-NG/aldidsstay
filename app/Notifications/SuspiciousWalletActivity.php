<?php

namespace App\Notifications;

use App\Models\Wallet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SuspiciousWalletActivity extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Wallet $wallet,
        public readonly int $movementsLastHour,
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
            ->subject('Unusual wallet activity — '.($hotel?->name ?? config('app.name')))
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line('Wallet '.$this->wallet->id.' has had '.$this->movementsLastHour.' movements in the last hour, which is above your hotel threshold.')
            ->line('Balance: '.number_format((float) $this->wallet->balance, 2).' '.$this->wallet->currency.'.')
            ->line('Please review the wallet ledger in the admin dashboard.');
    }
}
