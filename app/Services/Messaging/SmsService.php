<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends SMS and WhatsApp messages through the configured driver.
 *
 * "log" (default in development) records the message instead of sending it,
 * so local/staging runs never depend on a provider account. "http" POSTs
 * JSON to the configured provider bridge.
 */
class SmsService
{
    public function sendSms(?string $phone, string $message): bool
    {
        return $this->send($phone, $message, 'sms');
    }

    public function sendWhatsApp(?string $phone, string $message): bool
    {
        return $this->send($phone, $message, 'whatsapp');
    }

    private function send(?string $phone, string $message, string $channel): bool
    {
        if (blank($phone) || blank($message)) {
            return false;
        }

        if (! (bool) config('messaging.enabled', false)) {
            Log::info('[messaging disabled]', ['channel' => $channel, 'to' => $phone, 'message' => $message]);

            return false;
        }

        $driver = (string) config('messaging.driver', 'log');

        if ($driver === 'log') {
            Log::info("[$channel]", ['to' => $phone, 'message' => $message]);

            return true;
        }

        $url = config('messaging.webhook_url');

        if (blank($url)) {
            Log::warning('Messaging webhook URL is not configured; message skipped.', ['channel' => $channel, 'to' => $phone]);

            return false;
        }

        try {
            $response = Http::timeout((int) config('messaging.timeout', 10))
                ->withToken((string) config('messaging.api_key', ''))
                ->acceptJson()
                ->post($url, [
                    'channel' => $channel,
                    'to' => $phone,
                    'from' => config('messaging.from'),
                    'message' => $message,
                ]);

            if ($response->failed()) {
                Log::warning('Messaging provider rejected message.', [
                    'channel' => $channel,
                    'to' => $phone,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Messaging provider unreachable.', [
                'channel' => $channel,
                'to' => $phone,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
