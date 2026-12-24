<?php

/*
 * Betalningen genom Paddle — se [[ADR-0139 Betalningen genom Paddle]].
 * Läs aldrig värdena direkt: App\Support\Paddle\PaddleConfig::enabled() är den
 * enda platsen som svarar på om betalningen är på.
 */
return [

    'enabled' => (bool) env('PADDLE_ENABLED', false),

    // `sandbox` eller `live`.
    'environment' => env('PADDLE_ENVIRONMENT', 'sandbox'),

    'api_key' => env('PADDLE_API_KEY'),
    'client_token' => env('PADDLE_CLIENT_TOKEN'),
    'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),

    // Datum. Tomt betyder att inget slutdatum är satt.
    'founder_until' => env('PADDLE_FOUNDER_UNTIL'),

    // Pris-id:n hos Paddle (`pri_…`), nycklade på plankod.
    'prices' => [
        'pro' => env('PADDLE_PRICE_PRO'),
        'pro_founder' => env('PADDLE_PRICE_PRO_FOUNDER'),
        'pro_plus' => env('PADDLE_PRICE_PRO_PLUS'),
        'pro_plus_founder' => env('PADDLE_PRICE_PRO_PLUS_FOUNDER'),
    ],

];
