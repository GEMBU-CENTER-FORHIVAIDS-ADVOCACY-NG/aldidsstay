<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SMS / WhatsApp messaging
    |--------------------------------------------------------------------------
    |
    | driver: "log" writes messages to the application log only (development
    | and staging with no provider). driver: "http" POSTs JSON to a provider
    | bridge configured below — point MESSAGING_WEBHOOK_URL at your SMS or
    | WhatsApp provider's API endpoint (Twilio, Vonage, Termii, a small
    | serverless bridge, ...) and MESSAGING_API_KEY at its secret.
    |
    */

    'driver' => env('SMS_DRIVER', 'log'),

    'enabled' => env('SMS_ENABLED', false),

    'from' => env('SMS_FROM', config('app.name')),

    'webhook_url' => env('MESSAGING_WEBHOOK_URL'),

    'api_key' => env('MESSAGING_API_KEY'),

    'timeout' => (int) env('MESSAGING_TIMEOUT', 10),

];
