<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReviewInvite extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Booking|Order $reviewable) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reviewable = $this->reviewable;
        $hotel = $reviewable->hotel;
        $hotelName = $hotel?->name ?? config('app.name');
        $slug = $hotel?->slug;

        if ($reviewable instanceof Booking) {
            $subject = "How was your stay at {$hotelName}?";
            $reference = $reviewable->reference;
            $line = "Your stay (booking {$reference}) is complete. We'd love your feedback.";
            $url = $slug ? url("/h/{$slug}/review?booking={$reference}") : url('/');
        } else {
            $subject = "How was your order at {$hotelName}?";
            $reference = $reviewable->order_number;
            $line = "Your order {$reference} is complete. We'd love your feedback.";
            $url = $slug ? url("/h/{$slug}/review?order={$reference}") : url('/');
        }

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Hello '.($notifiable->name ?? 'there').',')
            ->line($line)
            ->line('Your review is verified and will appear after moderation.')
            ->action('Leave a review', $url)
            ->line('Thank you for choosing '.$hotelName.'.');
    }
}
