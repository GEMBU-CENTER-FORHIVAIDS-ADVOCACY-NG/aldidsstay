<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait HotelBrandedMail
{
    /**
     * Send as the hotel (its contact email + name, reply-to the hotel)
     * when the hotel has an email address configured.
     */
    protected function applyHotelBranding(MailMessage $message, ?string $hotelEmail, ?string $hotelName): MailMessage
    {
        if (filled($hotelEmail)) {
            $message->from($hotelEmail, $hotelName ?: config('mail.from.name'));
            $message->replyTo($hotelEmail, $hotelName);
        }

        return $message;
    }
}
